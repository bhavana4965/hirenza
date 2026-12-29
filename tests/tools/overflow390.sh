#!/bin/bash
# Phone-width check: opens every sidebar page of each staff role at 390 px in headless Edge on the QA copy
# and reports pages that scroll sideways. Needs a QA copy (bash tests/build-qa.sh) and Microsoft Edge.
#   bash tests/tools/overflow390.sh [folder] [db]     defaults: talentAssessmentAI_qa  hz_qa
# Each page gets its own temporary Edge profile and a 60 s limit, so one stuck page cannot block the rest.
NAME=${1:-talentAssessmentAI_qa}; DB=${2:-hz_qa}; QA=/c/xampp/htdocs/$NAME
EDGE="/c/Program Files (x86)/Microsoft/Edge/Application/msedge.exe"; P=/c/xampp/php/php.exe
[ -f "$QA/qa_shot.php" ] || { echo "no QA copy at $QA (run tests/build-qa.sh first)"; exit 2; }
cat > "$QA/qa_overflow.html" <<'HTML'
<!doctype html><html><body style="margin:0">
<iframe id="f" style="width:390px;height:900px;border:0"></iframe><pre id="r">pending</pre>
<script>
var q = new URLSearchParams(location.search), f = document.getElementById('f');
f.src = 'qa_shot.php?sid=' + encodeURIComponent(q.get('sid')) + '&to=' + encodeURIComponent(q.get('to'));
f.onload = function () { setTimeout(function () {
  var d = f.contentDocument, de = d.documentElement, out = 'path=' + f.contentWindow.location.pathname + ' clientW=' + de.clientWidth + ' scrollW=' + Math.max(de.scrollWidth, d.body ? d.body.scrollWidth : 0);
  var wide = []; d.querySelectorAll('body *').forEach(function (el) { var r = el.getBoundingClientRect(); if (r.right > de.clientWidth + 1 && r.width > 0 && getComputedStyle(el).position !== 'fixed') { var p = el, clipped = false; while ((p = p.parentElement) && p !== d.body) { var ox = getComputedStyle(p).overflowX; if (ox === 'auto' || ox === 'scroll' || ox === 'hidden') { clipped = true; break; } } if (!clipped) wide.push(el.tagName.toLowerCase() + (el.className && typeof el.className === 'string' ? '.' + el.className.split(' ')[0] : '') + '@' + Math.round(r.right)); } });
  document.getElementById('r').textContent = out + ' sticking-out=' + wide.slice(0, 6).join(',');
}, 1500); };
</script></body></html>
HTML
bad=0; ok=0; TMPROOT=$(cygpath -m "${TMP:-/tmp}" 2>/dev/null || echo "C:/Windows/Temp")
for role in admin account_manager recruiter hr; do
  out=$($P -r '
    $db=new PDO("mysql:host=localhost;dbname=".$argv[2],"root","",[PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
    $u=$db->query("SELECT * FROM users WHERE role=".$db->quote($argv[1])." AND is_active=1 ORDER BY id LIMIT 1")->fetch(); if(!$u){echo "none";exit;}
    $sid="ovf".bin2hex(random_bytes(6)); $s=["user"=>["id"=>(int)$u["id"],"email"=>$u["email"],"full_name"=>$u["full_name"],"role"=>$u["role"],"organization_name"=>$u["organization_name"],"profile_image"=>$u["profile_image"]],"csrf"=>"x".$sid,"last_activity"=>time()+3600,"session_version"=>(int)($u["session_version"]??0)];
    $o=""; foreach($s as $k=>$v) $o.=$k."|".serialize($v); file_put_contents("C:/xampp/tmp/sess_$sid",$o);
    $home=$argv[1]==="admin"?"admin-dashboard":"dashboard";
    $c=curl_init("http://localhost/".$argv[3]."/$home"); curl_setopt_array($c,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_COOKIE=>"PHPSESSID=$sid",CURLOPT_ENCODING=>""]); $b=(string)curl_exec($c);
    preg_match_all("#href=\"[^\"]*/".preg_quote($argv[3],"#")."/([a-z0-9-]+)\"#",$b,$m);
    echo $sid," ",implode(" ",array_values(array_diff(array_unique(array_merge([$home],$m[1])),["logout","login","change-password","profile"])));' $role $DB $NAME)
  [ "$out" = "none" ] && { echo "== $role: no active user"; continue; }
  sid=${out%% *}; pages=${out#* }
  echo "== $role"
  for p in $pages; do
    prof="$TMPROOT/hz_edge_ovf_${role}_${p}_$$"
    res=$(timeout 60 "$EDGE" --headless=new --disable-gpu --no-first-run --user-data-dir="$prof" --window-size=420,1100 --virtual-time-budget=20000 --dump-dom "http://localhost/$NAME/qa_overflow.html?sid=$sid&to=$p" 2>/dev/null | grep -o '<pre id="r">.*</pre>' | sed 's/<[^>]*>//g')
    rm -rf "$prof" 2>/dev/null
    if [[ "$res" =~ clientW=([0-9]+)\ scrollW=([0-9]+) ]] && [ "${BASH_REMATCH[2]}" -le "${BASH_REMATCH[1]}" ]; then ok=$((ok+1)); echo "  ok  $p"; else bad=$((bad+1)); echo "  BAD $p ${res:-no result (browser did not answer in 60 s)}"; fi
  done
  rm -f "C:/xampp/tmp/sess_$sid"
done
echo "$ok ok, $bad bad"
[ $bad -eq 0 ]
