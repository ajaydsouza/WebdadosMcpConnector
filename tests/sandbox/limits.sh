#!/usr/bin/env bash
# Limits per connection: reads, changes and emails sent, counted per token, through the
# webdadosmcpconnector.rate_limits filter (McpTestHooks sets small limits). Reseeds the sandbox.
set -u
APP=${FREESCOUT_SANDBOX_APP:-$HOME/freescout-sandbox/app}; D=$(cd "$(dirname "$0")" && pwd); T=$D/mcp.sh
q() { mysql freescout -N -e "$1"; }
php_app() { php -r 'require "'$APP'/vendor/autoload.php"; $app = require "'$APP'/bootstrap/app.php"; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap(); '"$1"; }
ok() { echo "  ok   $*"; }; fail() { echo "  FAIL $*"; FAILED=1; }; FAILED=0
php $D/seed.php $APP --reset > /dev/null
C=$(q "select id from conversations where subject='Order 1234 arrived damaged'")
q "delete from activity_logs where log_name='mcp_connector'"
# Windows of an hour, so the test cannot cross into a new one.
php_app "Cache::flush(); \Option::set('mcptesthooks.rate_limits', json_encode(['read' => [3, 3600], 'write' => [2, 3600]]));"

echo "1. defaults"
php_app 'echo json_encode(Modules\WebdadosMcpConnector\Support\RateLimit::LIMITS);' | grep -q '{"read":\[120,60\],"write":\[30,60\],"send":\[20,3600\]}' && ok "120 reads a minute, 30 changes a minute, 20 emails an hour" || fail "defaults"

echo "2. reads"
n=0; for i in 1 2 3; do $T agent whoami | grep -q "Too many" || n=$((n+1)); done
[ $n = 3 ] && ok "3 reads allowed" || fail "only $n allowed"
r=$($T agent get_conversation "{\"id\":$C}")
echo "$r" | grep -q "Too many reads through this connection (limit: 3 an hour). Try again in [0-9]* \(minutes\|seconds\)" && ok "4th refused, with the wait" || fail "$r"
$T admin whoami | grep -q "Too many" && fail "another connection blocked" || ok "another connection is not affected"
$T agentw whoami | grep -q "Too many" && fail "token with write scope blocked" || ok "each token counts on its own"

echo "3. changes counted apart from reads"
$T agentw add_note "{\"id\":$C,\"text\":\"one\"}" | grep -q "Too many" && fail "1st change refused" || ok "1st change"
$T agentw add_note "{\"id\":$C,\"text\":\"two\"}" | grep -q "Too many" && fail "2nd change refused" || ok "2nd change"
$T agentw add_note "{\"id\":$C,\"text\":\"three\"}" | grep -q "Too many changes" && ok "3rd change refused" || fail "3rd change allowed"
[ "$(q "select count(*) from threads where conversation_id=$C and body like '%three%'")" = 0 ] && ok "refused change not made" || fail "note added"
[ "$(q "select count(*) from activity_logs where log_name='mcp_connector' and description like 'Limit of 2 write calls%'")" = 1 ] && ok "logged once" || fail "not logged"

php_app "\Option::remove('mcptesthooks.rate_limits'); Cache::flush();"
echo; [ $FAILED = 0 ] && echo "ALL OK" || echo "SOME CHECKS FAILED"
