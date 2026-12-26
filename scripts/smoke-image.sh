#!/usr/bin/env bash
# Checks a built image without network access and without a real token.
set -euo pipefail

image="${1:?usage: smoke-image.sh IMAGE}"
fail() { printf '%s\n' "$@" >&2; exit 1; }
run=(docker run --rm -i --network none --read-only --cap-drop ALL --security-opt no-new-privileges)

user="$(docker inspect --format '{{.Config.User}}' "$image")"
test "$user" = '65532:65532' || fail "The image runs as '$user'."

# stdin stays open for a while after the last request, as with a real client
output="$({
	printf '%s\n' \
		'{"jsonrpc":"2.0","id":1,"method":"initialize","params":{"protocolVersion":"2025-06-18","capabilities":{},"clientInfo":{"name":"test","version":"1.0"}}}' \
		'{"jsonrpc":"2.0","id":2,"method":"tools/list"}'
	sleep 5
} | "${run[@]}" -e FIO_TOKEN_FIRMA=x -e FIO_TOKEN_OSOBNI=y "$image")" || fail 'The server failed:' "$output"
grep -qF 'Connected Fio accounts: firma, osobni.' <<<"$output" || fail 'Unexpected instructions:' "$output"
for tool in fio_list_accounts fio_list_transactions fio_send_domestic_payment fio_send_sepa_payment fio_send_foreign_payment; do
	grep -qF "\"name\":\"$tool\"" <<<"$output" || fail "Missing tool $tool:" "$output"
done

# the state must be writable in the volume and foreign payments need the full ICU data
output="$("${run[@]}" --entrypoint php "$image" -r '
	require "/app/vendor/autoload.php";
	DG\Fio\StateStore::forToken("x")->update(function (array &$state) { $state["test"] = 1; });
	if (count(glob("/data/fio-mcp-*.json")) !== 1) {
		throw new Exception("The state is not in /data.");
	}
	$payment = new DG\Fio\ForeignPayment(
		iban: "SK8711000000002613274871", bic: "TATRSKBX", amount: 1, recipientName: "Maroš Žluťoučký",
		recipientStreet: "Hlavná 1", recipientCity: "Žilina", recipientCountry: "SK", message: "Vratka",
		paymentReason: "384", currency: "CZK",
	);
	echo json_encode($payment->toArray(), JSON_UNESCAPED_UNICODE), "\n";
')" || fail 'PHP in the image failed:' "$output"
grep -qF 'Maros Zlutoucky' <<<"$output" || fail 'Diacritics are not transliterated:' "$output"

echo "Image $image passed."
