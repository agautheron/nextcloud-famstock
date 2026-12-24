#!/usr/bin/env bash
# End-to-end test of Stock against a running Nextcloud.
# Usage: tests/Integration/api-smoke.sh http://localhost:8080 admin admin
# The user must be an administrator (category management is tested too).
set -euo pipefail

BASE="${1:-http://localhost:8080}"
USER="${2:-admin}"
PASS="${3:-admin}"
APP="$BASE/index.php/apps/famstock"
API="$APP/api/items"
OCS="$BASE/ocs/v2.php/apps/famstock/api/v1"
TMP="$(mktemp -d)"
trap 'rm -rf "$TMP"' EXIT

fail() { echo "FAIL: $*" >&2; exit 1; }

# Session + CSRF token, exactly like the browser does (works on every Nextcloud version).
TOKEN="$(curl -sS -u "$USER:$PASS" -c "$TMP/jar" -b "$TMP/jar" "$BASE/index.php/csrftoken" \
	| php -r 'echo json_decode(file_get_contents("php://stdin"), true)["token"] ?? "";')"
[ -n "$TOKEN" ] || fail "could not get a CSRF token (is Nextcloud running at $BASE?)"

# web API call: call METHOD URL [curl args...] -> body in $TMP/body, status in $TMP/status
call() {
	local method="$1" url="$2"; shift 2
	curl -sS -u "$USER:$PASS" -b "$TMP/jar" -c "$TMP/jar" -H "requesttoken: $TOKEN" \
		-X "$method" -o "$TMP/body" -w '%{http_code}' "$@" "$url" > "$TMP/status"
}
# OCS call as a mobile client does it: basic auth, no cookie, OCS-APIRequest header
ocs() {
	local method="$1" url="$2"; shift 2
	local sep='?'; [[ "$url" == *\?* ]] && sep='&'
	curl -sS -u "$USER:$PASS" -H 'OCS-APIRequest: true' -H 'Accept: application/json' \
		-X "$method" -o "$TMP/body" -w '%{http_code}' "$@" "$url${sep}format=json" > "$TMP/status"
}
expect() { local got; got="$(cat "$TMP/status")"; [ "$got" = "$1" ] || fail "$2: expected HTTP $1, got $got: $(head -c 400 "$TMP/body")"; echo "ok - $2"; }
# json PATH -> value at a dotted path of the last body (numbers index lists)
json() { php -r '$d=json_decode(file_get_contents("php://stdin"), true); foreach (explode(".", $argv[1]) as $p) { $d=is_array($d) ? ($d[$p] ?? null) : null; } echo is_bool($d) ? ($d ? "true" : "false") : (is_array($d) ? json_encode($d) : $d);' "$1" < "$TMP/body"; }
check() { [ "$1" = "$2" ] || fail "$3: expected '$2', got '$1'"; }

# ---------------------------------------------------------------- web page
call GET "$APP/"; expect 200 "main page"
grep -q 'id="famstock"' "$TMP/body" || fail "main page has no app container"
call GET "$APP/item/123"; expect 200 "item page (QR target)"
grep -q 'data-open-item="123"' "$TMP/body" || fail "item page opens the item"

# ---------------------------------------------------------------- categories
call GET "$APP/api/categories"; expect 200 "list categories"
grep -q '"key":"ski_boots"' "$TMP/body" || fail "default categories exist"
php -r '$c=array_column(json_decode(file_get_contents("php://stdin"), true), null, "key"); exit(count($c["books"]["fields"][0]["options"] ?? []) > 1 ? 0 : 1);' < "$TMP/body" \
	|| fail "books have a list of types"

call POST "$APP/admin/categories" -H 'Content-Type: application/json' \
	--data '{"name":"Rollers & skates","icon":"🛼","sizeLabel":"EU size"}'
expect 201 "admin creates a category"
CAT_ID="$(json id)"; CAT_KEY="$(json key)"
check "$CAT_KEY" "rollers_skates" "slug of the new category"

call POST "$APP/admin/categories" -H 'Content-Type: application/json' --data '{"name":""}'
expect 400 "category without name rejected"

call PUT "$APP/admin/categories/$CAT_ID" -H 'Content-Type: application/json' --data '{"name":"Rollers"}'
expect 200 "admin renames the category"
check "$(json key)" "rollers_skates" "slug kept after rename"

call GET "$APP/admin/categories"; expect 200 "admin lists categories"
IDS="$(php -r '$c=json_decode(file_get_contents("php://stdin"), true); echo json_encode(array_reverse(array_column($c, "id")));' < "$TMP/body")"
ORIGINAL_ORDER="$(php -r '$c=json_decode(file_get_contents("php://stdin"), true); echo json_encode(array_column($c, "id"));' < "$TMP/body")"
call PUT "$APP/admin/categories/order" -H 'Content-Type: application/json' --data "{\"ids\":$IDS}"
expect 200 "admin reorders categories"
check "$(json 0.key)" "rollers_skates" "new order applied"

call PUT "$APP/admin/allowed-group" -H 'Content-Type: application/json' --data '{"group":"no-such-group"}'
expect 400 "unknown allowed group rejected"

# ---------------------------------------------------------------- items (web API)
call POST "$API" -H 'Content-Type: application/json' \
	--data '{"category":"ski_boots","name":"Chaussures de ski Léa","brand":"Rossignol","owner":"Léa","size":"24.5","quantity":"2","location":"Cave","state":"used","purchaseDate":"2025-11-02","price":"129,90","notes":"Taille petit"}'
expect 201 "create item"
ID="$(json id)"
check "$(json price)" "129.9" "price normalised"
check "$(json quantity)" "2" "quantity cast"
check "$(json revision)" "1" "first revision"

call POST "$API" -H 'Content-Type: application/json' --data '{"category":"boat","name":""}'
expect 400 "invalid item rejected"
[ -n "$(json errors.category)" ] || fail "category error reported"
[ -n "$(json errors.name)" ] || fail "name error reported"

call PUT "$API/$ID" -H 'Content-Type: application/json' --data '{"quantity":3,"state":"good","baseRevision":1}'
expect 200 "update item"
check "$(json quantity)" "3" "quantity updated"
check "$(json brand)" "Rossignol" "partial update keeps other fields"
check "$(json revision)" "2" "revision bumped"

call PUT "$API/$ID" -H 'Content-Type: application/json' --data '{"quantity":9,"baseRevision":1}'
expect 409 "stale update is a conflict"
check "$(json current.quantity)" "3" "conflict returns the current version"

call GET "$API?category=ski_boots"; expect 200 "list by category"
grep -q "\"id\":$ID," "$TMP/body" || fail "item listed"
call GET "$API?category=bike"; expect 200 "list other category"
grep -q "\"id\":$ID," "$TMP/body" && fail "item must not be listed under bike"

# photo upload (generated PNG with transparency)
php -r '$i=imagecreatetruecolor(2400,1200); imagesavealpha($i,true); imagefill($i,0,0,imagecolorallocatealpha($i,0,0,0,127)); imagefilledrectangle($i,100,100,800,800,imagecolorallocate($i,200,30,30)); imagepng($i,$argv[1]);' "$TMP/photo.png"
call POST "$API/$ID/photo" -F "photo=@$TMP/photo.png;type=image/png"
expect 200 "upload photo"
check "$(json hasPhoto)" "true" "hasPhoto set"

curl -sS -u "$USER:$PASS" -b "$TMP/jar" -o "$TMP/full.jpg" -w '%{http_code} %{content_type}' "$API/$ID/photo" > "$TMP/status"
grep -q '^200 image/jpeg' "$TMP/status" || fail "download photo: $(cat "$TMP/status")"
php -r '$s=getimagesize($argv[1]); exit($s[0]==1600 && $s[1]==800 ? 0 : 1);' "$TMP/full.jpg" || fail "photo resized to 1600px"
echo "ok - download resized photo"
curl -sS -u "$USER:$PASS" -b "$TMP/jar" -o "$TMP/thumb.jpg" "$API/$ID/photo?size=thumb"
php -r '$s=getimagesize($argv[1]); exit($s[0]==400 ? 0 : 1);' "$TMP/thumb.jpg" || fail "thumbnail is 400px"
echo "ok - thumbnail"

echo "not an image" > "$TMP/bad.jpg"
call POST "$API/$ID/photo" -F "photo=@$TMP/bad.jpg;type=image/jpeg"
expect 400 "non-image rejected"

call GET "$API/export.csv"; expect 200 "csv export"
grep -q 'Chaussures de ski Léa' "$TMP/body" || fail "csv contains the item"

# ---------------------------------------------------------------- category in use
call POST "$API" -H 'Content-Type: application/json' --data "{\"category\":\"$CAT_KEY\",\"name\":\"Rollers Tom\",\"size\":\"34\"}"
expect 201 "item in the new category"
ROLLER_ID="$(json id)"
call DELETE "$APP/admin/categories/$CAT_ID"
expect 400 "non-empty category cannot be deleted"
call DELETE "$API/$ROLLER_ID?baseRevision=1"; expect 200 "delete item with its revision"
call DELETE "$APP/admin/categories/$CAT_ID"; expect 200 "empty category deleted"
call PUT "$APP/admin/categories/order" -H 'Content-Type: application/json' --data "{\"ids\":$ORIGINAL_ORDER}"
expect 200 "original category order restored"

# ---------------------------------------------------------------- v1.2: user categories, fields, loans
call POST "$APP/api/categories" -H 'Content-Type: application/json' \
	--data '{"name":"Trottinettes","icon":"🛴","fields":[{"label":"Wheel size","type":"number"},{"label":"Serviced","type":"date"},{"label":"Foldable","type":"bool"}]}'
expect 201 "user creates a category with fields"
TROT_ID="$(json id)"; TROT_KEY="$(json key)"
check "$(json fields.0.key)" "wheel_size" "field key from its label"
check "$(json fields.2.type)" "bool" "field type kept"

call PUT "$APP/admin/categories/$TROT_ID" -H 'Content-Type: application/json' \
	--data '{"fields":[{"key":"wheel_size","label":"Wheels (mm)","type":"number"},{"key":"serviced","label":"Serviced","type":"date"}]}'
expect 200 "admin edits the fields"
check "$(json fields.0.key)" "wheel_size" "field key kept on rename"
check "$(json fields.0.label)" "Wheels (mm)" "field renamed"

call POST "$API" -H 'Content-Type: application/json' --data "{\"category\":\"$TROT_KEY\",\"name\":\"Trott\",\"extra\":{\"wheel_size\":\"abc\"}}"
expect 400 "invalid extra value rejected"
grep -q 'extra.wheel_size' "$TMP/body" || fail "extra error reported per field"

call POST "$API" -H 'Content-Type: application/json' \
	--data "{\"category\":\"$TROT_KEY\",\"name\":\"Trott\",\"extra\":{\"wheel_size\":\"120,5\",\"serviced\":\"2026-04-01\"},\"loans\":[{\"direction\":\"lent\",\"person\":\"Paul\",\"contact\":\"06 00\",\"start\":\"2026-11-01\",\"due\":\"2026-11-15\"}]}"
expect 201 "item with extra values and a loan"
TROT_ITEM="$(json id)"
check "$(json extra.wheel_size)" "120.5" "number field normalised"
check "$(json loans.0.person)" "Paul" "loan stored"
check "$(json loans.0.by)" "$USER" "loan author recorded"
LOAN_ID="$(json loans.0.id)"

call PUT "$API/$TROT_ITEM" -H 'Content-Type: application/json' \
	--data '{"loans":[{"direction":"lent","person":"Paul","start":"2026-11-01"},{"direction":"borrowed","person":"Léa","start":"2026-11-02"}]}'
expect 400 "two active loans rejected"

call GET "$API/export.csv"; expect 200 "csv export with loans"
grep -qE '(Lent to|Prêté à) Paul' "$TMP/body" || fail "csv shows the loan"
grep -q 'Wheels (mm): 120.5' "$TMP/body" || fail "csv shows the extra fields"

ocs PUT "$OCS/items/$TROT_ITEM" -H 'Content-Type: application/json' \
	--data "{\"baseRevision\":1,\"loans\":[{\"id\":\"$LOAN_ID\",\"direction\":\"lent\",\"person\":\"Paul\",\"start\":\"2026-11-01\",\"due\":\"2026-11-15\",\"returned\":\"2026-11-20\"}]}"
expect 200 "OCS returns the loan"
check "$(json ocs.data.loans.0.returned)" "2026-11-20" "return recorded"
check "$(json ocs.data.extra.serviced)" "2026-04-01" "extra values kept on partial update"

ocs POST "$OCS/categories" -H 'Content-Type: application/json' --data '{"name":"Luges"}'
expect 201 "OCS category creation"
LUGE_ID="$(json ocs.data.id)"; LUGE_KEY="$(json ocs.data.key)"

call DELETE "$API/$TROT_ITEM"; expect 200 "delete loan item"
ocs PUT "$OCS/categories/$LUGE_ID" -H 'Content-Type: application/json' \
	--data '{"fields":[{"label":"Type","type":"choice","options":["Bois"]}]}'
expect 200 "OCS: admin adds a list of choices"
ocs PUT "$OCS/categories/$LUGE_ID" -H 'Content-Type: application/json' \
	--data '{"fields":[{"key":"type","label":"Type","type":"choice","options":["Bois","Plastique"]}]}'
expect 200 "OCS: admin edits the list"
check "$(json ocs.data.key)" "$LUGE_KEY" "category key kept"
check "$(json ocs.data.name)" "Luges" "category name kept"
check "$(json ocs.data.fields.0.key)" "type" "field key kept"
check "$(json ocs.data.fields.0.options)" '["Bois","Plastique"]' "choices saved"
ocs PUT "$OCS/categories/$LUGE_ID" -H 'Content-Type: application/json' --data '{"fields":[{"label":"Type","type":"choice","options":[]}]}'
expect 400 "OCS: a list without choices is refused"
ocs PUT "$OCS/categories/999999" -H 'Content-Type: application/json' --data '{"fields":[]}'; expect 404 "OCS: unknown category"

# a normal user sees the categories but cannot change them
MEMBER="stock-member-$$"; MEMBER_PASS="Stock-Pass-$$-xyz"
ocs POST "$BASE/ocs/v2.php/cloud/users" --data-urlencode "userid=$MEMBER" --data-urlencode "password=$MEMBER_PASS"
expect 200 "create a normal user"
ADMIN_USER="$USER"; ADMIN_PASS="$PASS"; USER="$MEMBER"; PASS="$MEMBER_PASS"
ocs PUT "$OCS/categories/$LUGE_ID" -H 'Content-Type: application/json' --data '{"fields":[]}'
expect 403 "OCS: a normal user cannot edit a category"
ocs GET "$OCS/items"; expect 200 "OCS sync of a normal user"
grep -q '"choice-fields"' "$TMP/body" || fail "features listed for a normal user"
if grep -q 'edit-categories' "$TMP/body"; then fail "edit-categories announced to a normal user"; fi
USER="$ADMIN_USER"; PASS="$ADMIN_PASS"
ocs DELETE "$BASE/ocs/v2.php/cloud/users/$MEMBER"; expect 200 "delete the normal user"

call DELETE "$APP/admin/categories/$TROT_ID"; expect 200 "delete user category"
call DELETE "$APP/admin/categories/$LUGE_ID"; expect 200 "delete OCS category"

# ---------------------------------------------------------------- v1.3: choices, « Other », import
call GET "$APP/api/categories"; expect 200 "categories for v1.3"
OTHER_ID="$(php -r 'foreach (json_decode(file_get_contents("php://stdin"), true) as $c) { if ($c["key"] === "other") echo $c["id"]; }' < "$TMP/body")"
[ -n "$OTHER_ID" ] || fail "the « Other » category exists"
php -r 'foreach (json_decode(file_get_contents("php://stdin"), true) as $c) { if ($c["key"] === "other" && $c["protected"] === true) exit(0); } exit(1);' < "$TMP/body" \
	|| fail "« Other » is protected"
php -r 'foreach (json_decode(file_get_contents("php://stdin"), true) as $c) { if ($c["key"] === "shoes") { $f = array_column($c["fields"], null, "key"); exit(isset($f["type"]["options"], $f["season"]["options"]) && $f["type"]["type"] === "choice" ? 0 : 1); } } exit(1);' < "$TMP/body" \
	|| fail "shoes have Type and Season choice lists"
echo "ok - default categories of 1.3"

call DELETE "$APP/admin/categories/$OTHER_ID"; expect 400 "« Other » cannot be deleted"

call POST "$API" -H 'Content-Type: application/json' --data '{"category":"shoes","name":"Crampons","extra":{"type":"Ski"}}'
expect 400 "value outside the choices rejected"
grep -q 'extra.type' "$TMP/body" || fail "choice error reported per field"
call POST "$API" -H 'Content-Type: application/json' --data '{"category":"shoes","name":"Baskets","extra":{"type":"sport"}}'
expect 201 "choice value accepted"
check "$(json extra.type)" "Sport" "choice value takes the option's spelling"
call DELETE "$API/$(json id)"; expect 200 "delete choice item"

printf '\xEF\xBB\xBFCatégorie;Nom;Propriétaire;État;Prix;Date d'"'"'achat\nChaussures;Import A;Zoé;Neuf;12,50;06/12/2025\nKayaks;Import B;;;;\n;;Personne;;;\nSkis;Import C;;cassé;;\n' > "$TMP/import.csv"
call POST "$API/import/read" -F "file=@$TMP/import.csv;type=text/csv"
expect 200 "import: read the file"
check "$(json mapping)" '["category","name","owner","state","price","purchaseDate"]' "import: columns recognised"
ROWS="$(json rows)"
call POST "$API/import" -H 'Content-Type: application/json' --data "{\"rows\":$ROWS,\"mapping\":[\"category\",\"name\",\"owner\",\"state\",\"price\",\"purchaseDate\"],\"dryRun\":true}"
expect 200 "import: dry run"
check "$(json created)" "0" "dry run saves nothing"
check "$(json skipped)" "2" "dry run reports the invalid lines"
check "$(json rows.1.item.category)" "other" "unknown category goes to « Other »"
check "$(json rows.0.item.price)" "12.5" "price converted"
call POST "$API/import" -H 'Content-Type: application/json' --data "{\"rows\":$ROWS,\"mapping\":[\"category\",\"name\",\"owner\",\"state\",\"price\",\"purchaseDate\"],\"dryRun\":false}"
expect 200 "import"
check "$(json created)" "2" "valid lines imported"
call GET "$API"; expect 200 "list after import"
for id in $(php -r 'foreach (json_decode(file_get_contents("php://stdin"), true) as $i) { if (str_starts_with($i["name"], "Import ")) echo $i["id"], " "; }' < "$TMP/body"); do
	call DELETE "$API/$id"; expect 200 "delete imported item $id"
done

# ---------------------------------------------------------------- OCS API (mobile)
ocs GET "$BASE/ocs/v2.php/cloud/capabilities"; expect 200 "capabilities"
check "$(json ocs.data.capabilities.famstock.apiVersion)" "1" "famstock capability"
check "$(json ocs.data.capabilities.famstock.access)" "true" "capability says access granted"
grep -q '"features":\["create-categories","fields","loans","choice-fields","edit-categories"\]' "$TMP/body" || fail "capability lists the features"

ocs GET "$OCS/items"; expect 200 "OCS full sync"
check "$(json ocs.data.full)" "true" "full sync flagged"
grep -q "\"id\":$ID," "$TMP/body" || fail "OCS lists the item"
grep -q '"categories":\[' "$TMP/body" || fail "OCS sync includes categories"
grep -q '"features":\[' "$TMP/body" || fail "OCS sync includes the features"
SINCE="$(json ocs.data.serverTime)"

ocs PUT "$OCS/items/$ID" -H 'Content-Type: application/json' --data '{"location":"Garage","baseRevision":3}'
expect 200 "OCS update with revision"
check "$(json ocs.data.location)" "Garage" "OCS update applied"

ocs PUT "$OCS/items/$ID" -H 'Content-Type: application/json' --data '{"location":"Cave","baseRevision":1}'
expect 409 "OCS stale update is a conflict"
check "$(json ocs.data.current.location)" "Garage" "OCS conflict returns current"

ocs POST "$OCS/items" -H 'Content-Type: application/json' --data '{"category":"bike","name":"Draisienne","owner":"Tom"}'
expect 201 "OCS create"
BIKE_ID="$(json ocs.data.id)"

ocs POST "$OCS/items/$BIKE_ID/photo" -F "photo=@$TMP/photo.png;type=image/png"
expect 200 "OCS photo upload"
curl -sS -u "$USER:$PASS" -H 'OCS-APIRequest: true' -o "$TMP/ocs.jpg" -w '%{http_code} %{content_type}' "$OCS/items/$BIKE_ID/photo?size=thumb" > "$TMP/status"
grep -q '^200 image/jpeg' "$TMP/status" || fail "OCS photo download: $(cat "$TMP/status")"
echo "ok - OCS photo download"

ocs DELETE "$OCS/items/$BIKE_ID"; expect 200 "OCS delete"

ocs GET "$OCS/items?since=$SINCE"; expect 200 "OCS incremental sync"
check "$(json ocs.data.full)" "false" "incremental sync flagged"
grep -q "\"id\":$ID," "$TMP/body" || fail "changed item in incremental sync"
php -r '$d=json_decode(file_get_contents("php://stdin"), true); exit(in_array((int)$argv[1], $d["ocs"]["data"]["deleted"], true) ? 0 : 1);' "$BIKE_ID" < "$TMP/body" \
	|| fail "deleted item reported in incremental sync"
echo "ok - deletion reported to sync clients"

ocs GET "$OCS/items/999999"; expect 404 "OCS unknown item"

# ---------------------------------------------------------------- cleanup
call DELETE "$API/$ID/photo"; expect 200 "delete photo"
check "$(json hasPhoto)" "false" "hasPhoto cleared"
call GET "$API/$ID/photo"; expect 404 "photo gone"
call DELETE "$API/$ID"; expect 200 "delete item"
call GET "$API/$ID"; expect 404 "item gone"

echo "All API smoke tests passed."
