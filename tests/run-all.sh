#!/bin/bash
# Build a fresh QA copy and run every suite against it.
#   bash tests/run-all.sh             build talentAssessmentAI_qa / hz_qa, run all suites, then remove the copy
#   bash tests/run-all.sh --keep      keep the QA copy afterwards (to look at it in a browser)
# Prints one summary line per suite and every FAIL line; exits 1 if anything failed.
T=$(cd "$(dirname "$0")" && pwd); P=/c/xampp/php/php.exe
NAME=talentAssessmentAI_qa; DB=hz_qa; BASE=http://localhost/$NAME
OUT=$T/results; mkdir -p "$OUT"
bash "$T/build-qa.sh" $NAME $DB || exit 1
fail=0
for s in K L M N O A B C D E F G H I P Q R S T U V W X Y Z AA AB AC AD; do   # same order as the release runs
  log=$OUT/suite-$s.log
  ( cd "$T/suites/$s" && $P tests.php $BASE $DB > "$log" 2>&1 ); rc=$?
  echo "suite $s: $(tail -1 "$log")"
  grep "^FAIL" "$log" && fail=1; [ $rc -eq 0 ] || fail=1
done
( cd "$T/regression" && $P tests.php "$OUT/regression.json" > "$OUT/regression.log" 2>&1 ); rc=$?
line=$(tail -1 "$OUT/regression.log"); echo "regression: $line"
[[ "$line" =~ ^([0-9]+)\ /\ ([0-9]+)\ passed$ ]] && [ "${BASH_REMATCH[1]}" = "${BASH_REMATCH[2]}" ] || fail=1
$P "$T/tools/smoke.php" $BASE $DB > "$OUT/smoke.log" 2>&1
echo "smoke: $(tail -1 "$OUT/smoke.log")"; grep -q "no errors" "$OUT/smoke.log" || fail=1
if [ "$1" != "--keep" ]; then rm -rf /c/xampp/htdocs/$NAME; /c/xampp/mysql/bin/mysql -uroot -e "DROP DATABASE IF EXISTS $DB; DROP USER IF EXISTS '${DB}_app'@'localhost', '${DB}_app'@'127.0.0.1'"; fi
[ $fail -eq 0 ] && echo "ALL PASSED" || echo "SOME CHECKS FAILED (logs in tests/results/)"
exit $fail
