#!/usr/bin/env bash
# End-to-end smoke test of the FamStock REST API against a running Nextcloud.
# Usage: tests/Integration/api-smoke.sh http://localhost:8080 admin admin
set -euo pipefail

BASE="${1:-http://localhost:8080}"
USER="${2:-admin}"
PASS="${3:-admin}"
API="$BASE/index.php/apps/famstock/api/items"
TMP="$(mktemp -d)"
trap 'rm -rf "$TMP"' EXIT

fail() { echo "FAIL: $*" >&2; exit 1; }

# Session + CSRF token, exactly like the browser does (works on every Nextcloud version).
TOKEN="$(curl -sS -u "$USER:$PASS" -c "$TMP/jar" -b "$TMP/jar" "$BASE/index.php/csrftoken" \
	| php -r 'echo json_decode(file_get_contents("php://stdin"), true)["token"] ?? "";')"
[ -n "$TOKEN" ] || fail "could not get a CSRF token (is Nextcloud running at $BASE?)"

# call METHOD URL [curl args...] -> prints body, checks nothing; status in $TMP/status
call() {
	local method="$1" url="$2"; shift 2
	curl -sS -u "$USER:$PASS" -b "$TMP/jar" -c "$TMP/jar" -H "requesttoken: $TOKEN" -X "$method" -o "$TMP/body" -w '%{http_code}' "$@" "$url" > "$TMP/status"
	cat "$TMP/body"
}
expect() { local got; got="$(cat "$TMP/status")"; [ "$got" = "$1" ] || fail "$2: expected HTTP $1, got $got: $(cat "$TMP/body")"; echo "ok - $2"; }
json() { php -r '$d=json_decode(file_get_contents("php://stdin"), true); $k=explode(".", $argv[1]); foreach ($k as $p) { $d=$d[$p] ?? null; } echo is_bool($d) ? ($d ? "true" : "false") : $d;' "$1" < "$TMP/body"; }

# page renders
call GET "$BASE/index.php/apps/famstock/" > /dev/null; expect 200 "main page"
grep -q 'id="famstock"' "$TMP/body" || fail "main page has no app container"

# create
call POST "$API" -H 'Content-Type: application/json' \
	--data '{"category":"ski_boots","name":"Chaussures de ski Léa","brand":"Rossignol","owner":"Léa","size":"24.5","quantity":"2","location":"Cave","state":"used","purchaseDate":"2025-11-02","price":"129,90","notes":"Taille petit"}' > /dev/null
expect 201 "create item"
ID="$(json id)"
[ "$(json price)" = "129.9" ] || fail "price normalised"
[ "$(json quantity)" = "2" ] || fail "quantity cast"

# validation
call POST "$API" -H 'Content-Type: application/json' --data '{"category":"boat","name":""}' > /dev/null
expect 400 "invalid item rejected"
[ -n "$(json errors.category)" ] || fail "category error reported"
[ -n "$(json errors.name)" ] || fail "name error reported"

# update (partial)
call PUT "$API/$ID" -H 'Content-Type: application/json' --data '{"quantity":3,"state":"good"}' > /dev/null
expect 200 "update item"
[ "$(json quantity)" = "3" ] || fail "quantity updated"
[ "$(json brand)" = "Rossignol" ] || fail "partial update keeps other fields"

# list + filter
call GET "$API?category=ski_boots" > /dev/null; expect 200 "list by category"
grep -q "\"id\":$ID" "$TMP/body" || fail "item listed"
call GET "$API?category=bike" > /dev/null; expect 200 "list other category"
grep -q "\"id\":$ID" "$TMP/body" && fail "item must not be listed under bike"

# photo upload (generated PNG with transparency)
php -r '$i=imagecreatetruecolor(2400,1200); imagesavealpha($i,true); imagefill($i,0,0,imagecolorallocatealpha($i,0,0,0,127)); imagefilledrectangle($i,100,100,800,800,imagecolorallocate($i,200,30,30)); imagepng($i,$argv[1]);' "$TMP/photo.png"
call POST "$API/$ID/photo" -F "photo=@$TMP/photo.png;type=image/png" > /dev/null
expect 200 "upload photo"
[ "$(json hasPhoto)" = "true" ] || fail "hasPhoto set"

curl -sS -u "$USER:$PASS" -b "$TMP/jar" -c "$TMP/jar" -H "requesttoken: $TOKEN" -o "$TMP/full.jpg" -w '%{http_code} %{content_type}' "$API/$ID/photo" > "$TMP/status"
grep -q '^200 image/jpeg' "$TMP/status" || fail "download photo: $(cat "$TMP/status")"
php -r '$s=getimagesize($argv[1]); exit($s[0]==1600 && $s[1]==800 ? 0 : 1);' "$TMP/full.jpg" || fail "photo resized to 1600px"
echo "ok - download resized photo"
curl -sS -u "$USER:$PASS" -b "$TMP/jar" -c "$TMP/jar" -H "requesttoken: $TOKEN" -o "$TMP/thumb.jpg" "$API/$ID/photo?size=thumb"
php -r '$s=getimagesize($argv[1]); exit($s[0]==400 ? 0 : 1);' "$TMP/thumb.jpg" || fail "thumbnail is 400px"
echo "ok - thumbnail"

# bad photo
echo "not an image" > "$TMP/bad.jpg"
call POST "$API/$ID/photo" -F "photo=@$TMP/bad.jpg;type=image/jpeg" > /dev/null
expect 400 "non-image rejected"

# csv export
call GET "$API/export.csv" > /dev/null; expect 200 "csv export"
grep -q 'Chaussures de ski Léa' "$TMP/body" || fail "csv contains the item"

# photo delete, item delete
call DELETE "$API/$ID/photo" > /dev/null; expect 200 "delete photo"
[ "$(json hasPhoto)" = "false" ] || fail "hasPhoto cleared"
call GET "$API/$ID/photo" > /dev/null; expect 404 "photo gone"
call DELETE "$API/$ID" > /dev/null; expect 200 "delete item"
call GET "$API/$ID" > /dev/null; expect 404 "item gone"

echo "All API smoke tests passed."
