#!/usr/bin/env bash
# Checks the built HTTP image with dummy tokens in secrets. The bank's address leads to the container
# itself, so nothing can reach the real API. Needs curl and jq.
set -euo pipefail

image="${1:?usage: smoke-http-image.sh IMAGE}"
container="fio-mcp-smoke-$$-$RANDOM"
tokenA='DUMMYbytesea0123456789'
tokenB='DUMMYosobni0123456789'
work="$(mktemp -d)"
trap 'docker rm -f "$container" >/dev/null 2>&1 || true; rm -rf "$work"' EXIT
fail() { printf '%s\n' "$@" >&2; docker logs "$container" >&2 || true; exit 1; }

options=(
	--read-only --cap-drop ALL --security-opt no-new-privileges
	--add-host fioapi.fio.cz:127.0.0.1
	# must be ignored, the image never sends payments
	-e FIO_ALLOW_PAYMENTS=1 -e FIO_READ_ONLY=0
)

# a wrong configuration stops the container with an explanation
if output="$(docker run --rm "${options[@]}" "$image" 2>&1)"; then
	fail 'The container started without a token.'
fi
grep -qF 'FIO_TOKEN is not set' <<<"$output" || fail 'Unexpected error without a token:' "$output"

printf '%s\n' "$tokenA" > "$work/fio_token_bytesea"
printf '%s\n' "$tokenB" > "$work/fio_token_osobni"
chmod 0444 "$work"/fio_token_*
docker run -d --name "$container" "${options[@]}" -p 127.0.0.1::8000 \
	-v "$work/fio_token_bytesea:/run/secrets/fio_token_bytesea:ro" \
	-v "$work/fio_token_osobni:/run/secrets/fio_token_osobni:ro" \
	"$image" >/dev/null
url="http://$(docker port "$container" 8000/tcp)"

for _ in $(seq 40); do
	health="$(curl -s -m 15 "$url/healthz" || true)"
	[ "$health" = ok ] && break
	sleep 0.5
done
[ "$health" = ok ] || fail "Health endpoint: $health"

# post BODY: prints the JSON-RPC message, whether it came as JSON or as an event stream
session=()
post() {
	curl -sS -m 30 -D "$work/headers" ${session[@]+"${session[@]}"} \
		-H 'Content-Type: application/json' -H 'Accept: application/json, text/event-stream' \
		-d "$1" "$url/mcp" | sed 's/^data: //' | grep '^{' || true
}
# check MESSAGE JSON FILTER [JQ OPTION...]
check() { jq -e "${@:4}" "$3" <<<"$2" >/dev/null || fail "$1" "$2"; }
call() { post "$(jq -nc --arg name "$1" --argjson arguments "$2" '{jsonrpc: "2.0", id: 9, method: "tools/call", params: {$name, $arguments}}')"; }

response="$(post '{"jsonrpc":"2.0","id":1,"method":"initialize","params":{"protocolVersion":"2025-06-18","capabilities":{},"clientInfo":{"name":"test","version":"1.0"}}}')"
check 'Initialization failed:' "$response" '.result.instructions | contains("Connected Fio accounts: bytesea, osobni.") and contains("read-only") and (contains("fio_send") | not)'
id="$(tr -d '\r' < "$work/headers" | awk -F': ' 'tolower($1) == "mcp-session-id" {print $2}')"
[ -n "$id" ] || fail 'The server is not stateful, Mcp-Session-Id is missing.'
session=(-H "Mcp-Session-Id: $id" -H 'MCP-Protocol-Version: 2025-06-18')
post '{"jsonrpc":"2.0","method":"notifications/initialized"}' >/dev/null

response="$(post '{"jsonrpc":"2.0","id":2,"method":"tools/list"}')"
check 'Unexpected tools:' "$response" '[.result.tools[].name] | sort == ["fio_list_accounts", "fio_list_transactions"]'
check 'Unexpected schema of fioAccount:' "$response" \
	'.result.tools[] | select(.name == "fio_list_transactions").inputSchema.properties.fioAccount | .type | index("string") != null'

payment='{"account":"1234567899/2010","amount":1,"currency":"CZK","fioAccount":"osobni"}'
for tool in fio_send_domestic_payment fio_send_sepa_payment fio_send_foreign_payment; do
	response="$(call "$tool" "$payment")"
	check "$tool is callable:" "$response" '.error.message | ascii_downcase | contains("not found")'
done

response="$(call fio_list_transactions '{}')"
check 'fioAccount is not required:' "$response" '.result.isError and (.result.content[0].text | contains("choose one with fioAccount: bytesea, osobni"))'
response="$(call fio_list_transactions '{"fioAccount":"osobni"}')"
check 'Unexpected result without the bank:' "$response" '.result.isError and (.result.content[0].text | startswith("Request to Fio failed"))'
response="$(call fio_list_accounts '{}')"
check 'Unexpected accounts:' "$response" '.result.content[0].text | fromjson | [.accounts[] | [.fioAccount, .paymentsAllowed]] == [["bytesea", false], ["osobni", false]]'

# tokens must stay inside the PHP process
logs="$(docker logs "$container" 2>&1)"
exposed="$logs$(
	docker inspect "$container"
	docker history --no-trunc "$image"
	docker top "$container" -eo pid,args
	docker exec "$container" sh -c 'cat /proc/[0-9]*/environ /proc/[0-9]*/cmdline 2>/dev/null | tr "\0" "\n"'
)"
! grep -qE "$tokenA|$tokenB" <<<"$exposed" || fail 'A token leaked.'
! grep -qF 'jsonrpc' <<<"$logs" || fail 'Messages are logged.'
[ "$(docker exec "$container" id -u)" = 65532 ] || fail 'The container does not run as 65532.'
docker exec "$container" sh -c 'touch /data/test && rm /data/test' || fail '/data is not writable.'

[ "$(curl -s -m 15 -o /dev/null -w '%{http_code}' -X DELETE "${session[@]}" "$url/mcp")" = 200 ] || fail 'The session cannot be closed.'
response="$(post '{"jsonrpc":"2.0","id":3,"method":"tools/list"}')"
check 'The closed session still works:' "${response:-null}" '.result == null'

docker stop -t 10 "$container" >/dev/null
[ "$(docker inspect --format '{{.State.ExitCode}}' "$container")" = 0 ] || fail 'The container did not stop cleanly.'
echo "Image $image passed."
