#!/usr/bin/env bash
# tests/run.sh <panel> (byteprint-creator ...) [own] [part]: every test. The extension of this folder has to be installed there.
# "own" as the second word: units and panel test the code of this folder inside their processes. "real" always needs the same code installed:
# there the node, the worker and the panel's own processes answer.
# It makes people, eggs, ports and servers of its own (creatx-), and takes only those away again. The settings of the panel stand as before.
cd "$(dirname "$0")/.." || exit 2
export MSYS_NO_PATHCONV=1
[ -n "$1" ] || { echo "usage: tests/run.sh <panel> [own] [part]"; exit 2; }
box=$1-panel-1 bad=0 own=""; shift
[ "$1" = own ] && { own="-e CREATORX=/tmp/creatx"; shift; }
docker exec "$box" sh -c 'rm -rf /tmp/creatx; mkdir -p /tmp/creatx' && tar -cf - tests php routes plans.json database resources extension.json | docker exec -i "$box" tar -C /tmp/creatx -xf - || { echo "did not run, the files could not be copied"; exit 1; }
same=$(docker exec "$box" sh -c 'for part in php routes resources database extension.json; do diff -r /tmp/creatx/$part /app/extensions/creator/$part; done >/dev/null 2>&1 && echo yes')
[ -n "$own" ] || [ "$same" = yes ] || { echo "did not run, $box has other code installed than this folder"; exit 1; }

part() {
    out=$(docker exec -u nginx $own "$box" timeout "$2" php "/tmp/creatx/tests/$1.php" 2>&1); code=$?
    count=$(printf '%s\n' "$out" | tail -1 | sed -n -e 's/^\([0-9]*\) asked, 0 wrong$/\1/p')
    if [ "$code" = 0 ] && [ -n "$count" ]; then echo "$1: $count right"; else printf '%s\n' "$out" | head -80 | cut -c1-900; echo "$1: FAILED (code $code)"; bad=1; fi
}
want=${1:-all}
if [ "$want" = all ] || [ "$want" = page ]; then
    if out=$(node tests/page.mjs 2>&1); then echo "page: $(printf '%s\n' "$out" | tail -1 | cut -d' ' -f1) right"; else printf '%s\n' "$out"; echo "page: FAILED"; bad=1; fi
fi
[ "$want" = all ] || [ "$want" = units ] && part units 300
[ "$want" = all ] || [ "$want" = panel ] && part panel 2400
if [ "$want" = all ] || [ "$want" = real ]; then
    if [ "$same" = yes ]; then own="" part real 2400; else echo "real: did not run, other code is installed"; bad=1; fi
fi
# Beside our other extensions, only when asked for: they have to be installed there.
[ "$want" = near ] && own="" part near 1200
docker exec -u nginx $own "$box" timeout 300 php /tmp/creatx/tests/setup.php clean >/dev/null || { echo "clean: FAILED"; bad=1; }
docker exec "$box" rm -rf /tmp/creatx
exit $bad
