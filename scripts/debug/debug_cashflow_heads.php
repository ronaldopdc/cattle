<?php
// Diagnóstico: cabeças de entrada/saída do Livro Caixa por parceria de um proprietário.
// Uso: php scripts/debug/debug_cashflow_heads.php "Emival"
require __DIR__ . '/../../src/config.php';
$needle = $argv[1] ?? '';
$st = $pdo->prepare("SELECT p.*, own.name owner_name, inv.name investor_name, conf.name conf_name
  FROM partnerships p JOIN partners own ON own.id=p.owner_id JOIN partners inv ON inv.id=p.investor_id
  LEFT JOIN partners conf ON conf.id=p.confinamento_id
  WHERE own.name LIKE ? OR (p.owner_id=p.investor_id AND conf.name LIKE ?)");
$st->execute(["%$needle%", "%$needle%"]);
$tot = 0;
foreach ($st->fetchAll() as $p) {
  echo "== Parceria #{$p['id']} owner={$p['owner_name']} inv={$p['investor_name']} conf={$p['conf_name']} start={$p['start_date']} total={$p['total_value']}\n";
  $lots = $pdo->prepare("SELECT pl.*, l.lot_number, l.animal_count, l.protocol_weight, l.indexed_price, l.max_advance_percent FROM partnership_lots pl JOIN lots l ON l.id=pl.lot_id WHERE pl.partnership_id=?");
  $lots->execute([$p['id']]);
  $in = 0;
  foreach ($lots->fetchAll() as $l) {
    $others = $pdo->prepare("SELECT pl.partnership_id, pl.projected_value, pl.monthly_rate, pl.slaughter_date, p.start_date FROM partnership_lots pl JOIN partnerships p ON p.id=pl.partnership_id WHERE pl.lot_id=?");
    $others->execute([$l['lot_id']]);
    $sum = 0; $mine = 0; $list=[];
    foreach ($others->fetchAll() as $o) {
      $m = (strtotime($o['slaughter_date']) - strtotime($o['start_date']))/86400/30; if ($m<=0) $m=0.0001;
      $pr = $o['projected_value'] / pow(1+$o['monthly_rate']/100, $m);
      $sum += $pr; $list[] = "#{$o['partnership_id']}";
      if ($o['partnership_id']==$p['id']) $mine=$pr;
    }
    $maxAdv = ($l['protocol_weight']*$l['animal_count']/30)*$l['indexed_price']*$l['max_advance_percent']/100;
    $alloc = $maxAdv>0 ? round($l['animal_count']*($sum>0?$mine/$sum:0)) : 0;
    $in += $alloc;
    echo "  lote {$l['lot_number']} (id {$l['lot_id']}) cab={$l['animal_count']} maxAdv=".round($maxAdv,2)." frac=".round($sum>0?$mine/$sum:0,4)." alocadas=$alloc parcerias=".implode(',',$list)."\n";
  }
  $liq = $pdo->prepare("SELECT id,date,lot_id,quantity,amount_principal,amount_total FROM partnership_liquidations WHERE partnership_id=? ORDER BY date");
  $liq->execute([$p['id']]);
  $out = 0;
  foreach ($liq->fetchAll() as $q) { $out += intval($q['quantity']); echo "  liq {$q['date']} lot={$q['lot_id']} qtd={$q['quantity']} princ={$q['amount_principal']} total={$q['amount_total']}\n"; }
  echo "  ENTRADA=$in SAIDA(qtd explícita)=$out SALDO=".($in-$out)."\n";
  $tot += $in-$out;
}
echo "SALDO TOTAL: $tot\n";
