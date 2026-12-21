<?php
require __DIR__ . '/lib/bootstrap.php';
exigir_login();

$db = db();
$seg = semana_painel();
preparar_pauta();
$pessoa = eu();
$pes = $pessoa === 'todas' ? pessoas() : [$pessoa];

$st = $db->prepare("SELECT o.data, o.recorrente, o.marcador AS oc_marcador, d.id, d.titulo, d.status, d.responsavel, d.progresso, d.tipo,
    (SELECT COUNT(*) FROM notas n WHERE n.demanda_id = d.id) + (SELECT COUNT(*) FROM comentarios c WHERE c.demanda_id = d.id) AS n_anot
  FROM ocorrencias o JOIN demandas d ON d.id = o.demanda_id WHERE o.semana = ? AND d.responsavel = ? ORDER BY CASE o.marcador WHEN 'Prioridade I' THEN 0 WHEN 'Prioridade II' THEN 1 WHEN 'Atrasado' THEN 2 WHEN 'Postergado' THEN 4 ELSE 3 END,o.id");
$st->execute([$seg,eu()]);
$grade = [];
foreach ($st as $r) $grade[$r['responsavel']][$r['recorrente'] ? 'R' : $r['data']][] = $r;
$st = $db->prepare('SELECT * FROM ausencias WHERE semana = ? AND responsavel = ?');
$st->execute([$seg,eu()]);
$aus = [];
foreach ($st as $r) $aus[$r['responsavel']][$r['data']] = $r['texto'];
foreach ($db->query("SELECT *,marcador oc_marcador,0 n_anot FROM pauta WHERE origem='manual'") as $manual) {
    $grade[eu()][$manual['primeira_data']][]=$manual;
}
$temRec = false;
foreach ($pes as $n) if (!empty($grade[$n]['R'])) $temRec = true;

cabecalho('Agenda da semana', 'agenda');
?>
<div class="page-head">
  <div><h1>Agenda da semana</h1><p class="muted">Sprint de <?= h(semana_label($seg)) ?>, incluindo demandas manuais</p></div>
</div>
<?php navegar_semana(); ?>
<div class="filtros">

  <div class="legenda"><?php foreach (array_keys(cfg('marcadores')) as $m) echo chip_marcador($m); ?></div>
</div>

<?php foreach ($pes as $n): ?>
  <?php if (count($pes) > 1): ?><h2 class="sec"><?= h($n) ?></h2><?php endif; ?>
  <div class="semana <?= $temRec ? 'com-rec' : '' ?>">
    <?php for ($i = 0; $i < 7; $i++): if ($i>=5 && empty($grade[$n][mais_dias($seg,$i)])) continue; $d = mais_dias($seg, $i); $itens = $grade[$n][$d] ?? []; ?>
      <section class="col <?= $d === hoje() ? 'hoje' : '' ?>" id="d<?= $i ?>">
        <header><strong><?= h(DIAS_LONGOS[($i + 1)%7]) ?></strong><span><?= h(data_br($d)) ?></span></header>
        <?php if (isset($aus[$n][$d])): ?><div class="ausencia"><?= h($aus[$n][$d]) ?></div><?php endif; ?>
        <?php foreach ($itens as $it): ?>
          <a class="tk <?= in_array($it['status'], ['concluida', 'cancelada'], true) ? 'tk-feita' : '' ?>" style="--c:<?= h(cor_marcador($it['oc_marcador'])) ?>" href="demanda.php?semana=<?= $seg ?>&amp;id=<?= (int) $it['id'] ?>" title="<?= h($it['oc_marcador'] ?: 'Sem marcador') ?>">
            <span class="tk-tit"><?= h($it['titulo']) ?></span>
            <small><?= h($it['oc_marcador'] ?: '') ?></small><span class="tk-meta"><?= pill_status($it['status']) ?><?php if ($it['n_anot']): ?><span class="muted"><?= icone('nota') ?><?= (int) $it['n_anot'] ?></span><?php endif; ?></span>
          </a>
        <?php endforeach; ?>
        <?php if (!$itens && !isset($aus[$n][$d])): ?><p class="vazio small">Sem demandas</p><?php endif; ?>
      </section>
    <?php endfor; ?>
    <?php if ($temRec): ?>
      <section class="col"><header><strong>Recorrente</strong><span>toda a semana</span></header>
        <?php foreach ($grade[$n]['R'] ?? [] as $it): ?>
          <a class="tk" style="--c:<?= h(cor_marcador($it['oc_marcador'])) ?>" href="demanda.php?semana=<?= $seg ?>&amp;id=<?= (int) $it['id'] ?>"><span class="tk-tit"><?= h($it['titulo']) ?></span><small><?= h($it['oc_marcador'] ?: '') ?></small><span class="tk-meta"><?= pill_status($it['status']) ?></span></a>
        <?php endforeach; ?>
      </section>
    <?php endif; ?>
  </div>
<?php endforeach; ?>
<?php rodape();
