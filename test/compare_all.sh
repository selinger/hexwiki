#!/bin/sh
# Render all diagrams with two versions of hexboard.php, in chunks of
# 100, and compare them pixel by pixel. Requires docker (for PHP 5.5)
# and node with playwright.
#
# Usage: compare_all.sh OLD_HEXBOARD_PHP NEW_HEXBOARD_PHP DIAGRAMS_JSON WORKDIR [--redraw]
#
# With --redraw, the new version is redrawn by hexboard.js (from the
# same directory as NEW_HEXBOARD_PHP) before comparing; this checks
# that the JavaScript drawing code agrees with the PHP code.

set -e
OLD=$(realpath "$1"); NEW=$(realpath "$2"); JSON=$(realpath "$3"); WORK=$(realpath "$4"); REDRAW="$5"
TEST=$(dirname "$(realpath "$0")")
NEWDIR=$(dirname "$NEW")
mkdir -p "$WORK"
{ echo '<style>'; cat "$NEWDIR/hexboard.css"; echo '</style><script>'; cat "$NEWDIR/hexboard.js"; echo '</script>'; } > "$WORK/foot.html"
N=$(python3 -c "import json,sys; print(len(json.load(open(sys.argv[1]))))" "$JSON")
FAIL=0
i=0
while [ $i -lt $N ]; do
    ONLY=$(python3 -c "import sys; a,n=int(sys.argv[1]),int(sys.argv[2]); print(','.join(str(k) for k in range(a,min(a+100,n))))" $i $N)
    docker run --rm -v "$TEST:/t:ro" -v "$(dirname "$OLD"):/old:ro" -v "$NEWDIR:/new:ro" -v "$(dirname "$JSON"):/j:ro" -v "$WORK:/w" php:5.5-cli sh -c \
        "php /t/render.php /old/$(basename "$OLD") /j/$(basename "$JSON") --only=$ONLY > /w/a.html 2>/dev/null; php /t/render.php /new/$(basename "$NEW") /j/$(basename "$JSON") --only=$ONLY --foot=/w/foot.html > /w/b.html 2>/dev/null"
    node "$TEST/compare.js" "$WORK/a.html" "$WORK/b.html" $REDRAW || FAIL=1
    i=$((i+100))
done
exit $FAIL
