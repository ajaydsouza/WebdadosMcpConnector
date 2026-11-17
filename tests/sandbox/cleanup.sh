#!/usr/bin/env bash
# Daily cleanup: expired codes, refresh tokens and app access tokens go; old app registrations go
# only when no connection is left; personal tokens and live connections stay.
set -u
APP=${FREESCOUT_SANDBOX_APP:-$HOME/freescout-sandbox/app}; D=$(cd "$(dirname "$0")" && pwd)
q() { mysql freescout -N -e "$1"; }
ok() { echo "  ok   $*"; }; fail() { echo "  FAIL $*"; FAILED=1; }; FAILED=0
P=webdadosmcpconnector_
U=$(q "select id from users where email='agent@sandbox.test'")
q "delete from ${P}oauth_clients where client_id like 'cleanup-%'; delete from ${P}oauth_codes where client_id like 'cleanup-%';
   delete from ${P}oauth_refresh_tokens where client_id like 'cleanup-%'; delete from ${P}tokens where name like 'cleanup-%';"
client() { q "insert into ${P}oauth_clients (client_id,name,redirect_uris,last_used_at,created_at,updated_at) values ('cleanup-$1','$1','[]',$2,$3,$3)"; }
client old-unused   "now() - interval 100 day" "now() - interval 200 day"
client never-used   "null"                     "now() - interval 100 day"
client recent       "now() - interval 10 day"  "now() - interval 200 day"
client old-live     "now() - interval 100 day" "now() - interval 200 day"
client old-code     "now() - interval 100 day" "now() - interval 200 day"
refresh() { q "insert into ${P}oauth_refresh_tokens (token_hash,family,client_id,user_id,scopes,expires_at,used_at,created_at,updated_at) values (sha2(rand(),256),'cleanupfam','cleanup-$1',$U,'read',$2,$3,now(),now())"; }
refresh old-live "now() + interval 5 day" "null"
refresh old-live "now() + interval 5 day" "now()"
refresh recent   "now() - interval 1 day" "null"
q "insert into ${P}oauth_codes (code_hash,client_id,user_id,redirect_uri,code_challenge,scopes,expires_at,created_at,updated_at) values
   (sha2(rand(),256),'cleanup-old-code',$U,'x','x','read',now() + interval 5 minute,now(),now()),
   (sha2(rand(),256),'cleanup-recent',$U,'x','x','read',now() - interval 1 minute,now(),now())"
tok() { q "insert into ${P}tokens (user_id,name,type,selector,secret_hash,scopes,expires_at,revoked_at,family,created_at,updated_at) values ($U,'cleanup-$1','$2',substr(md5(rand()),1,16),sha2(rand(),256),'read',$3,$4,$5,now(),now())"; }
tok oauth-expired  oauth    "now() - interval 8 day"  "null" "'cleanupfam'"
tok oauth-revoked  oauth    "now() + interval 1 hour" "now() - interval 8 day" "'cleanupfam'"
tok oauth-recent   oauth    "now() - interval 1 day"  "null" "'cleanupfam'"
tok oauth-a-only   oauth    "now() - interval 30 day" "null" "'cleanupfam2'"
tok personal-old   personal "null" "now() - interval 300 day" "null"

echo "1. scheduled daily"
php -r 'require "'$APP'/vendor/autoload.php"; $app = require "'$APP'/bootstrap/app.php"; $k = $app->make(Illuminate\Contracts\Console\Kernel::class); $k->bootstrap();
  foreach ($app->make(Illuminate\Console\Scheduling\Schedule::class)->events() as $e) { if (strpos($e->command, "webdadosmcpconnector:cleanup")) { echo $e->expression; } }' | grep -q "^23 4 \\* \\* \\*" && ok "every day at 04:23" || fail "not scheduled"

echo "2. run"
(cd $APP && php artisan webdadosmcpconnector:cleanup > /dev/null)
left() { q "select group_concat($2 order by $2) from ${P}$1 where $2 like 'cleanup-%'"; }
[ "$(left oauth_clients client_id)" = "cleanup-old-code,cleanup-old-live,cleanup-recent" ] && ok "old registrations without a connection removed, the rest kept" || fail "clients: $(left oauth_clients client_id)"
[ "$(left oauth_codes client_id)" = "cleanup-old-code" ] && ok "expired code removed" || fail "codes: $(left oauth_codes client_id)"
[ "$(q "select count(*) from ${P}oauth_refresh_tokens where client_id like 'cleanup-%'")" = 2 ] && ok "expired refresh token removed, used but unexpired kept" || fail "refresh tokens"
[ "$(left tokens name)" = "cleanup-oauth-a-only,cleanup-oauth-recent,cleanup-personal-old" ] && ok "old app access tokens removed, newest per sign-in and personal token kept" || fail "tokens: $(left tokens name)"

q "delete from ${P}oauth_clients where client_id like 'cleanup-%'; delete from ${P}oauth_codes where client_id like 'cleanup-%';
   delete from ${P}oauth_refresh_tokens where client_id like 'cleanup-%'; delete from ${P}tokens where name like 'cleanup-%';"
echo; [ $FAILED = 0 ] && echo "ALL OK" || echo "SOME CHECKS FAILED"
