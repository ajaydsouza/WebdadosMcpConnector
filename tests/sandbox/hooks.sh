#!/usr/bin/env bash
# Connector hooks against the sandbox, through the McpTestHooks module (tests/sandbox/McpTestHooks,
# linked into the sandbox's Modules and active). Reseeds the sandbox first.
# Covers webdadosmcpconnector.mailbox_ids, webdadosmcpconnector.write_allowed and core's
# conversation.reply_button.enabled / conversation.note_button.enabled.
set -u
APP=${FREESCOUT_SANDBOX_APP:-$HOME/freescout-sandbox/app}; D=$(cd "$(dirname "$0")" && pwd); T=$D/mcp.sh
q() { mysql freescout -N -e "$1"; }
opt() { php -r 'require "'$APP'/vendor/autoload.php"; $app = require "'$APP'/bootstrap/app.php"; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap(); \Option::set("mcptesthooks.'$1'", "'$2'");'; }
reset_opts() { for o in hide_mailbox refuse_mailbox no_reply_mailbox no_note_mailbox present; do opt $o 0; done; }
ok() { echo "  ok   $*"; }; fail() { echo "  FAIL $*"; FAILED=1; }; FAILED=0
php $D/seed.php $APP --reset > /dev/null; reset_opts
SUPPORT=$(q "select id from mailboxes where email='support@sandbox.test'"); SALES=$(q "select id from mailboxes where email='sales@sandbox.test'")
C=$(q "select id from conversations where subject='Order 1234 arrived damaged'"); C2=$(q "select id from conversations where subject='Invoice needs a VAT number'"); CS=$(q "select id from conversations where subject='Bulk order quote for 200 frames'")

echo "1. mailbox_ids hides a mailbox from an admin"
opt hide_mailbox $SALES
$T admin list_mailboxes | grep -q '"Sales"' && fail "Sales listed" || ok "not in list_mailboxes"
$T admin search_conversations '{"query":"hotel"}' | grep -q '"total": 0' && ok "not in search" || fail "found in search"
$T admin get_conversation "{\"id\":$CS}" | grep -q "no access" && ok "get_conversation refused" || fail "get_conversation allowed"
$T admin get_customer '{"email":"ana.silva@example.com"}' | grep -q "Bulk order" && fail "listed in get_customer" || ok "not in get_customer"
$T admin list_users "{\"mailbox_id\":$SALES}" | grep -q "no access" && ok "list_users refused" || fail "list_users allowed"
opt hide_mailbox 0
$T admin list_mailboxes | grep -q '"Sales"' && ok "back when the filter allows it" || fail "Sales still hidden"
$T admin list_mailboxes | grep -q '"archived": false' && ok "archived flag present" || fail "no archived flag"

echo "2. write_allowed refuses, per conversation in batches"
opt refuse_mailbox $SUPPORT
r=$($T agentw change_status "{\"ids\":[$C,$C2],\"status\":\"pending\"}")
[ "$(echo "$r" | grep -c 'Test hooks: writes refused')" = 2 ] && ok "both refused with the module's message" || fail "$r"
[ "$(q "select status from conversations where id=$C")" = 1 ] && ok "nothing changed" || fail "status changed"
r=$($T agentw add_note "{\"id\":$C,\"text\":\"x\"}"); echo "$r" | grep -q "Test hooks: writes refused on this mailbox (add_note)" && ok "add_note refused, operation name passed" || fail "$r"
r=$($T agentw save_draft "{\"id\":$C,\"text\":\"x\"}"); echo "$r" | grep -q "Test hooks" && ok "save_draft refused" || fail "$r"
[ "$(q "select count(*) from webdadosmcpconnector_audit where success=0 and message like 'Test hooks%'")" -ge 4 ] && ok "refusals in the audit log" || fail "refusals not audited"
opt refuse_mailbox 0

echo "3. core Reply and Note button filters"
opt no_reply_mailbox $SUPPORT
r=$($T agentw save_draft "{\"id\":$C,\"text\":\"x\"}"); echo "$r" | grep -q "Replying is not available" && ok "save_draft refused when Reply is hidden" || fail "$r"
r=$($T agentw add_note "{\"id\":$C,\"text\":\"note while reply hidden\"}"); echo "$r" | grep -q '"ok": true' && ok "notes still allowed" || fail "$r"
opt no_reply_mailbox 0; opt no_note_mailbox $SUPPORT
r=$($T agentw add_note "{\"id\":$C,\"text\":\"x\"}"); echo "$r" | grep -q "Notes are not available" && ok "add_note refused when Note is hidden" || fail "$r"
r=$($T agentw change_status "{\"ids\":[$C],\"status\":\"pending\"}"); echo "$r" | grep -q '"ok": true' && ok "status changes unaffected by button filters" || fail "$r"
reset_opts

echo "4. present filters add keys, never overwrite, survive exceptions"
opt present 1
r=$($T admin list_mailboxes); echo "$r" | grep -q '"test_hook": "added"' && echo "$r" | grep -q '"name": "Support"' && ok "mailbox: key added, name kept" || fail "mailbox: $(echo "$r" | head -c 300)"
r=$($T admin search_conversations '{"per_page":1}'); echo "$r" | grep -q '"test_hook": "added"' && ! echo "$r" | grep -q '"status": "overwritten"' && ok "conversation: key added, status kept" || fail "conversation"
r=$($T admin get_conversation "{\"id\":$C2}"); [ "$(echo "$r" | grep -c '"test_hook": "added"')" -ge 2 ] && ! echo "$r" | grep -q '"kind": "overwritten"' && ok "thread: key added, kind kept" || fail "thread"
opt present 2
r=$($T admin get_conversation "{\"id\":$C2}"); echo "$r" | grep -q '"threads"' && ! echo "$r" | grep -q '"isError": true' && ok "a failing filter is ignored, the tool still answers" || fail "$(echo "$r" | head -c 300)"
reset_opts

echo; [ $FAILED = 0 ] && echo "ALL OK" || echo "SOME CHECKS FAILED"
