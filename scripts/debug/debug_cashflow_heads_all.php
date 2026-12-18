<?php
// Diagnóstico: saldo de cabeças do Livro Caixa por proprietário (lógica atual x corrigida).
require __DIR__ . '/../../src/config.php';
require __DIR__ . '/../../src/financial_calculations.php';
$ps = $pdo->query("SELECT p.*, own.name owner_name, conf.name conf_name FROM partnerships p JOIN partners own ON own.id=p.owner_id LEFT JOIN partners conf ON conf.id=p.confinamento_id")->fetchAll();
$alloc = $pdo->query("SELECT pl.lot_id, pl.partnership_id, pl.projected_value, pl.monthly_rate, pl.slaughter_date, p.start_date FROM partnership_lots pl JOIN partnerships p ON p.id=pl.partnership_id")->fetchAll();
$lotSum = [];
$pr = function($a){ $m=(strtotime($a['slaughter_date'])-strtotime($a['start_date']))/86400/30; if($m<=0)$m=0.0001; return $a['projected_value']/pow(1+$a['monthly_rate']/100,$m); };
foreach ($alloc as $a) { $lotSum[$a['lot_id']] = ($lotSum[$a['lot_id']] ?? 0) + $pr($a); }
$res = [];
foreach ($ps as $p) {
  $name = ($p['owner_id']==$p['investor_id'] && $p['confinamento_id']) ? $p['conf_name'] : $p['owner_name'];
  $st=$pdo->prepare("SELECT pl.*, p.start_date, l.animal_count, l.protocol_weight, l.indexed_price, l.max_advance_percent FROM partnership_lots pl JOIN partnerships p ON p.id=pl.partnership_id JOIN lots l ON l.id=pl.lot_id WHERE pl.partnership_id=?");
  $st->execute([$p['id']]); $in=0;
  foreach ($st->fetchAll() as $l) { $maxAdv=($l['protocol_weight']*$l['animal_count']/30)*$l['indexed_price']*$l['max_advance_percent']/100; if($maxAdv>0){ $mine=$pr($l); $tot=$lotSum[$l['lot_id']]?:$mine; $in+=round($l['animal_count']*($tot>0?$mine/$tot:0)); } }
  $avg = $in>0 ? $p['total_value']/$in : 0;
  $st=$pdo->prepare("SELECT * FROM partnership_liquidations WHERE partnership_id=?"); $st->execute([$p['id']]); $liqs=$st->fetchAll();
  // atual
  $cp=0;$cc=0;$outA=0;
  foreach($liqs as $q){ $n=intval($q['quantity']??0); if($n>0){$outA+=$n;} elseif($avg>0 && $q['amount_principal']>0){ $cp+=$q['amount_principal']; $nc=round($cp/$avg); $outA+=$nc-$cc; $cc=$nc; } }
  $outB = array_sum(estimateLiquidationHeadCounts($liqs, $in, $p['total_value']));
  $res[$name]['in'] = ($res[$name]['in']??0)+$in; $res[$name]['outA']=($res[$name]['outA']??0)+$outA; $res[$name]['outB']=($res[$name]['outB']??0)+$outB;
  if ($in-$outA<0 || $in-$outB<0 || $outA!=$outB) echo "Parceria #{$p['id']} ($name): entrada=$in saida_antes=$outA saida_agora=$outB\n";
}
echo "\nPor proprietário (todo o período): entrada / saldo antes / saldo agora\n";
foreach($res as $n=>$r) printf("%-55s %5d %5d %5d\n",$n,$r['in'],$r['in']-$r['outA'],$r['in']-$r['outB']);
