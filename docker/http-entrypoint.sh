#!/bin/sh
set -eu

php /app/docker/http-server.php --check

# --logLevel must stay none: the other levels log whole messages, that is account movements
exec node /app/docker/supergateway/node_modules/supergateway/dist/index.js \
	--stdio 'php /app/docker/http-server.php' \
	--outputTransport streamableHttp --stateful --sessionTimeout 1800000 \
	--host 0.0.0.0 --port 8000 --streamableHttpPath /mcp \
	--healthEndpoint /healthz --healthCheck server \
	--logLevel none
