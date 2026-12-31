#!/bin/bash
# Chạy mã mới cạnh mã đang dùng trên cùng dữ liệu, chỉ đọc. Trang đang chạy không bị chép đè.
set -eu
PHP=${PHP:-/opt/alt/php83/usr/bin/php}
WEB=$1; S=$2; P=$3
[ -f "$WEB/noitru.php" ] && [ ! -L "$S" ]
case "$S" in */xm-thu) ;; *) exit 2;; esac
[ -L "$S/data" ] && rm "$S/data"
rm -rf "$S"; mkdir -m 0700 "$S"
CDS_DEPLOY_PATH="$S" $PHP tools/deploy_cds.php
[ ! -e "$S/data" ] || { echo "Bản thử có sẵn data"; exit 2; }
ln -s "$WEB/data" "$S/data"
$PHP tools/noitru_meal_totals.php "$WEB" "$P/so-suat-cu.json"
$PHP tools/noitru_meal_totals.php "$S" "$P/so-suat-moi.json"
rm "$S/data"; rm -rf "$S"
$PHP -r '
$a=json_decode(file_get_contents($argv[1]),true);$b=json_decode(file_get_contents($argv[2]),true);$bad=0;$t="";
foreach($b["months"] as $m=>$x){$e=$x["bep"]??null;unset($x["bep"]);$y=$a["months"][$m]??[];unset($y["bep"]);$same=$x===$y;$form=$e===$x["so_thang"];$bad+=!$same;
$diff=[];foreach($x as $k=>$v)if(($y[$k]??null)!==$v)$diff[]=$k;$t.="$m giong=".($same?"co":"KHONG ".implode(",",$diff))." bieu_moi=".($form?"khop":"lech ".json_encode($e))." so_thang=".json_encode($x["so_thang"])." luot=".$x["luot"]." gao=".$x["gao_kg"]."\n";}
if(array_keys($a["months"])!==array_keys($b["months"])||$a["rice_balance"]!==$b["rice_balance"]||$a["settings"]!==$b["settings"])$bad++;
$t.="ton_gao cu=".$a["rice_balance"]." moi=".$b["rice_balance"]." khoa=".json_encode($b["settings"])."\nKET_QUA ".($bad?"LECH":"KHOP")." ".date("c")."\n";
file_put_contents($argv[3],$t);echo $t;exit($bad?1:0);' "$P/so-suat-cu.json" "$P/so-suat-moi.json" "$P/so-suat-ket-qua.txt"
