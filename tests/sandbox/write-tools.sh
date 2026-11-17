#!/usr/bin/env bash
# Write tools against the sandbox, on freshly seeded data. Needs writes_enabled on and the
# FREESCOUT_SANDBOX_AGENT_WRITE_TOKEN (agent, write scope) in "${FREESCOUT_SANDBOX_ENV:-$HOME/.freescout-sandbox.env}".
# Usage: write-tools.sh   (reseeds the sandbox first)
set -u
APP=${FREESCOUT_SANDBOX_APP:-$HOME/freescout-sandbox/app}; D=$(cd "$(dirname "$0")" && pwd); T=$D/mcp.sh
q() { mysql freescout -N -e "$1"; }
ok() { echo "  ok   $*"; }; fail() { echo "  FAIL $*"; FAILED=1; }; FAILED=0
php $D/seed.php $APP --reset > /dev/null
id_of() { q "select id from conversations where subject='$1'"; }
C_CC=$(id_of 'Order 1234 arrived damaged'); C_VAT=$(id_of 'Invoice needs a VAT number'); C_CLOSED=$(id_of 'Change delivery address'); C_SALES=$(id_of 'Bulk order quote for 200 frames')

echo "1. Tools offered"
n=$(source "${FREESCOUT_SANDBOX_ENV:-$HOME/.freescout-sandbox.env}"; curl -s -X POST $FREESCOUT_SANDBOX_URL/mcp-connector -H "Authorization: Bearer $FREESCOUT_SANDBOX_AGENT_TOKEN" -d '{"jsonrpc":"2.0","id":1,"method":"tools/list"}' | grep -o '"name":"change_status"' | wc -l)
[ "$n" = 0 ] && ok "read-only token has no write tools" || fail "read-only token sees write tools"

echo "2. change_status"
r=$($T agentw change_status "{\"ids\":[$C_CC,$C_CLOSED,999999],\"status\":\"closed\"}")
echo "$r" | grep -q '"Already closed."' && echo "$r" | grep -q '"ok": false' && ok "per-conversation results (changed, already set, not found)" || fail "$r"
[ "$(q "select status from conversations where id=$C_CC")" = 3 ] && ok "status stored" || fail "status not stored"
[ "$(q "select count(*) from threads where conversation_id=$C_CC and type=4 and action_type=1 and created_by_user_id=2")" = 1 ] && ok "core history entry by the agent" || fail "no history entry"
r=$($T agentw change_status "{\"ids\":[$C_SALES],\"status\":\"closed\"}"); echo "$r" | grep -q '"ok": false' && [ "$(q "select status from conversations where id=$C_SALES")" = 1 ] && ok "no access to another mailbox" || fail "Sales changed: $r"

echo "3. assign"
$T agentw assign "{\"ids\":[$C_VAT],\"assignee\":\"unassigned\"}" > /dev/null; [ "$(q "select ifnull(user_id,'none') from conversations where id=$C_VAT")" = none ] && ok "unassign" || fail "unassign"
$T agentw assign "{\"ids\":[$C_VAT],\"assignee\":\"me\"}" > /dev/null; [ "$(q "select user_id from conversations where id=$C_VAT")" = 2 ] && ok "assign to me" || fail "assign me"
r=$($T agentw assign "{\"ids\":[$C_VAT],\"assignee\":\"999\"}"); echo "$r" | grep -q "No active user" && ok "unknown user refused" || fail "$r"

echo "4. add_note keeps status, assignee and CC"
before=$(q "select concat(status,'/',ifnull(user_id,'-'),'/',ifnull(cc,'')) from conversations where id=$C_CC")
$T agentw add_note "{\"id\":$C_CC,\"text\":\"Line one\nline two\n\nNew paragraph <b>not html</b>\"}" > /dev/null
after=$(q "select concat(status,'/',ifnull(user_id,'-'),'/',ifnull(cc,'')) from conversations where id=$C_CC")
[ "$before" = "$after" ] && ok "conversation unchanged ($after)" || fail "changed: $before -> $after"
q "select body from threads where conversation_id=$C_CC and type=3 order by id desc limit 1" | grep -q '&lt;b&gt;not html&lt;/b&gt;' && ok "text escaped, not HTML" || fail "body not escaped"

echo "5. save_draft keeps recipients, updates instead of duplicating"
r=$($T agentw save_draft "{\"id\":$C_CC,\"text\":\"Hi Ana\"}"); DR=$(echo "$r" | python3 -c "import json,sys; print(json.load(sys.stdin).get('draft_id',0))")
[ "$(q "select concat(\`to\`,cc) from threads where id=$DR")" = '["ana.silva@example.com"]["pedro.silva@example.com"]' ] && ok "draft to customer, CC kept" || fail "draft recipients"
[ "$(q "select cc from conversations where id=$C_CC")" = '["pedro.silva@example.com"]' ] && ok "conversation CC kept" || fail "conversation CC lost"
$T agentw save_draft "{\"id\":$C_CC,\"draft_id\":$DR,\"text\":\"Hi Ana, again\"}" > /dev/null
[ "$(q "select count(*) from threads where conversation_id=$C_CC and state=1")" = 1 ] && ok "update did not duplicate" || fail "duplicate draft"
$T admin get_conversation "{\"id\":$C_CC}" | grep -q '"draft": true' && fail "admin sees agent draft" || ok "other users do not see the draft"

echo "6. discard_draft"
$T agentw discard_draft "{\"draft_id\":$DR}" > /dev/null; [ "$(q "select count(*) from threads where conversation_id=$C_CC and state=1")" = 0 ] && ok "discarded" || fail "still there"
r=$($T agentw discard_draft "{\"draft_id\":$(q "select id from threads where conversation_id=$C_VAT and type=2 limit 1")}"); echo "$r" | grep -q "Not one of your unsent drafts" && ok "sent reply cannot be discarded" || fail "$r"

echo "7. audit"
[ "$(q "select count(*) from webdadosmcpconnector_audit where details like '%Hi Ana%' or details like '%Line one%'")" = 0 ] && ok "no message text stored" || fail "text in audit"

echo; [ $FAILED = 0 ] && echo "ALL OK" || echo "SOME CHECKS FAILED"
