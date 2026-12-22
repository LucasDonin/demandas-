<?php
require __DIR__.'/lib/bootstrap.php';
exigir_login();
$db = db();
$etapas = ['nova'=>'A fazer','andamento'=>'Em produção','aguardando'=>'Em aprovação','ajustes'=>'Ajustes','concluida'=>'Entregue'];

$semana = semana_painel();
$dias = [];
for ($i=0; $i<7; $i++) $dias[] = mais_dias($semana, $i);
$hoje = hoje();
$dia = $_GET['dia'] ?? '';
if ($dia !== 'recorrentes' && !in_array($dia, $dias, true)) {
    $dia = in_array($hoje, $dias, true) ? $hoje : $semana;
}
$linkDia = static fn(string $data) => 'quadro.php?' . http_build_query([
    'semana' => $data === 'recorrentes' ? $semana : segunda_de($data), 'dia' => $data
]);

if ($_SERVER['REQUEST_METHOD']==='POST') {
    csrf_check();
    $id=(int)($_POST['id']??0);
    $op=$_POST['op']??'';
    $dest=$_POST['status']??'';
    $db->beginTransaction();
    try {
        $q=$db->prepare('SELECT status,responsavel FROM demandas WHERE id=?');
        $q->execute([$id]);
        $d=$q->fetch();
        if (!$d || $d['responsavel']!==eu() || !isset($etapas[$d['status']])) {
            flash('Demanda indisponível. Atualize o quadro.','erro');
        } elseif ($op==='mover' && isset($etapas[$dest]) && $dest!==$d['status']) {
            if ($d['status']!==($_POST['de']??'')) {
                flash('Esta demanda mudou em outra janela. Confira a nova etapa.','erro');
            } else {
                $db->prepare("UPDATE demandas SET status=?, progresso=CASE WHEN ?='concluida' THEN 100 WHEN status='concluida' THEN 0 ELSE progresso END, atualizado_em=? WHERE id=?")->execute([$dest,$dest,agora(),$id]);
                registrar($id,'alteracao',$etapas[$d['status']].' → '.$etapas[$dest]);
            }
        } elseif ($op==='iniciar' && $d['status']!=='concluida') {
            $db->prepare('INSERT OR IGNORE INTO tempos(demanda_id,inicio) VALUES (?,?)')->execute([$id,time()]);
            if (!$db->query('SELECT changes()')->fetchColumn()) flash('Pare o cronômetro ativo antes de iniciar outro.','erro');
        } elseif ($op==='parar') {
            $db->prepare('UPDATE tempos SET fim=? WHERE demanda_id=? AND fim IS NULL')->execute([time(),$id]);
        }
        $db->commit();
    } catch(Throwable $e) {
        $db->rollBack();
        flash('Não foi possível salvar. Tente novamente.','erro');
    }
    voltar($linkDia($dia));
}

// Uma mesma demanda pode ter prioridades diferentes e datas não consecutivas.
$sql = <<<'SQL'
WITH dias AS (
    SELECT demanda_id, CASE WHEN recorrente=1 THEN 'recorrentes' ELSE data END AS dia, marcador
    FROM ocorrencias WHERE semana=:semana
    UNION ALL
    SELECT id, COALESCE(prazo,substr(criado_em,1,10)), marcador FROM demandas
    WHERE origem='manual' AND COALESCE(prazo,substr(criado_em,1,10)) BETWEEN :semana AND :domingo
)
SELECT d.id,d.status,d.titulo,d.progresso,d.prazo,a.dia,a.marcador,
       COALESCE((SELECT SUM(COALESCE(fim,:agora)-inicio) FROM tempos WHERE demanda_id=d.id),0) AS segundos
FROM dias a JOIN demandas d ON d.id=a.demanda_id
WHERE d.responsavel=:pessoa AND (d.origem='manual' OR d.na_planilha=1) AND d.status!='cancelada'
ORDER BY CASE a.marcador WHEN 'Prioridade I' THEN 0 WHEN 'Prioridade II' THEN 1
          WHEN 'Atrasado' THEN 2 WHEN 'Postergado' THEN 4 ELSE 3 END,
          d.prioridade='alta' DESC,d.prazo IS NULL,d.prazo,d.atualizado_em DESC,d.id
SQL;
$q = $db->prepare($sql);
$q->execute(['semana'=>$semana,'domingo'=>$dias[6],'agora'=>time(),'pessoa'=>eu()]);
$agenda = [];
foreach ($q as $d) {
    // Se houver repetições no mesmo dia, vale o marcador de maior prioridade.
    $agenda[$d['dia']][$d['id']] ??= $d;
}
$aus = $db->prepare('SELECT data,texto FROM ausencias WHERE responsavel=? AND semana=?');
$aus->execute([eu(),$semana]);
$ausencias = $aus->fetchAll(PDO::FETCH_KEY_PAIR);
$lista = [];
foreach ($agenda[$dia] ?? [] as $d) $lista[$d['status']][] = $d;
$rec = $dia === 'recorrentes';
$tituloDia = $rec ? 'Recorrentes da semana' : DIAS_LONGOS[date('w',strtotime($dia))] . ', ' . data_br($dia);
$ref = $rec ? $semana : $dia;
$total = count($agenda[$dia] ?? []);
$feitas = count($lista['concluida'] ?? []);
cabecalho('Kanban','quadro');
?>
<style>
.k-head{align-items:center;gap:14px;margin-bottom:18px}
.k-head p{font-size:14px;margin-top:6px}
.k-controls{display:flex;align-items:center;gap:6px}
.k-controls .btn{height:38px;padding:0 12px;font-size:13px}
.k-controls .k-today{color:var(--lime)}
.k-days{display:grid;grid-template-columns:repeat(7,minmax(0,1fr));gap:8px;margin-bottom:16px}
.k-days a,.k-rec{display:flex;align-items:center;gap:8px;background:var(--panel);border:1px solid var(--line);border-radius:15px;padding:12px 14px}
.k-days a{justify-content:space-between}
.k-days a:hover,.k-rec:hover,.k-days a.today{border-color:var(--lime)}
.k-days a:focus-visible,.k-controls a:focus-visible{outline:2px solid var(--lime);outline-offset:2px}
.k-days time{display:flex;align-items:baseline;flex-wrap:wrap;gap:6px;font-size:21px;line-height:1.25;font-weight:800}
.k-days time span{font-size:12px;font-weight:700;color:var(--muted)}
.k-count{display:grid;place-items:center;font-size:12px;font-weight:800;background:var(--panel-3);min-width:24px;height:24px;padding:0 5px;border-radius:20px}
.k-days a[aria-current],.k-controls a[aria-current]{background:var(--lime);color:var(--lime-ink);border-color:var(--lime)}
.k-days a[aria-current] span{color:inherit}
.k-days a[aria-current] .k-count,.k-rec[aria-current] .k-count{background:#0002}
.k-info{display:flex;align-items:center;justify-content:space-between;gap:8px;margin:0 0 16px;flex-wrap:wrap;font-size:13px}
.k-info p{margin:0}
.k-rec{padding:6px 10px;border-radius:24px;font-weight:700}
.k-note{display:flex;align-items:center;gap:8px;flex-wrap:wrap}
.k-note strong{font-weight:700}
.k-empty{padding:38px 16px;text-align:center;border:1px dashed var(--line);border-radius:18px;color:var(--muted)}
.k-empty p{color:var(--text);font-weight:700;margin:10px 0 0}
.board{grid-template-columns:repeat(5,minmax(201px,1fr))}
.board h2{padding:6px 3px;font-size:13px}
.board .ticket{min-width:0}
.board .ticket progress{min-width:0;max-width:100%}
@media(min-width:821px) and (max-width:1390px){
 .app{grid-template-columns:214px minmax(0,1fr)}
 .main{padding-left:22px;padding-right:22px}
 .side{padding-left:12px;padding-right:12px}
 .side nav a{padding-left:9px;padding-right:9px;gap:9px}
}
@media(max-width:1390px){
 .board{grid-template-columns:repeat(5,minmax(168px,1fr));gap:8px}
 .board section{padding:7px}
 .board h2{gap:5px;font-size:13px;padding:8px 2px}
 .board .ticket{padding:9px;gap:10px}
 .board .ticket div{gap:4px}
 .board .ticket select{padding:6px 3px}
 .board .ticket .btn{font-size:11px}
}
@media(max-width:1100px){
 .k-days a{padding:10px;flex-direction:column;gap:6px}
 .k-days time{flex-direction:column;align-items:center;gap:2px}
}
@media(max-width:600px){
 .k-days{gap:4px}
 .k-days a{padding:9px 0;border-radius:12px}
 .k-days time{font-size:18px}
 .k-days time span,.k-count{font-size:11px}
 .k-count{height:20px;min-width:20px}
 .k-head h1{font-size:25px}
 .k-controls{width:100%;justify-content:space-between}
 .k-controls .btn{padding:0 10px}
 .board{grid-template-columns:repeat(5,minmax(min(79vw,295px),1fr));scroll-snap-type:x proximity}
 .board section{scroll-snap-align:start;padding:10px}
 .board .ticket{padding:12px}
 .board .ticket .btn,.board .ticket select{padding:9px;font-size:13px}
}
</style>
<div class="page-head k-head">
  <div>
    <h1>Meu quadro</h1>
    <p class="muted"><?= h(eu()) ?> · <?= h(data_br($semana)) ?> a <?= h(data_br($dias[6])) ?></p>
  </div>
  <nav class="k-controls" aria-label="Navegar entre semanas">
    <a class="btn" aria-label="Semana anterior" title="Semana anterior" href="<?= h($linkDia(mais_dias($ref,-7))) ?>"><?= icone('seta-e') ?></a>
    <a class="btn k-today" href="<?= h($linkDia($hoje)) ?>">Hoje</a>
    <a class="btn" aria-label="Próxima semana" title="Próxima semana" href="<?= h($linkDia(mais_dias($ref,7))) ?>"><?= icone('seta-d') ?></a>
  </nav>
</div>
<nav class="k-days" aria-label="Demandas por dia">
  <?php foreach ($dias as $i=>$data):
    $n = count($agenda[$data] ?? []);
    $idx = ($i+1)%7;
    $rotulo = DIAS_LONGOS[$idx].', '.data_br($data).', '.$n.($n===1?' demanda':' demandas');
  ?>
    <a href="<?= h($linkDia($data)) ?>" class="<?= $data===$hoje?'today':'' ?>" <?= $data===$dia?'aria-current="date"':'' ?> aria-label="<?= h($rotulo) ?>">
      <time datetime="<?= $data ?>"><span><?= h(DIAS_CURTOS[$idx]) ?></span><?= substr($data,8,2) ?></time>
      <span class="k-count"><?= $n ?></span>
    </a>
  <?php endforeach; ?>
</nav>
<div class="k-info">
  <div class="k-note">
    <strong><?= h($tituloDia) ?></strong>
    <?php if (isset($ausencias[$dia])): ?><span class="tag"><?= h($ausencias[$dia]) ?></span><?php endif; ?>
    <?php if ($total): ?><span class="muted"><?= $feitas ?> de <?= $total ?> <?= $total===1?'demanda entregue':'demandas entregues' ?></span><?php endif; ?>
  </div>
  <?php if (!empty($agenda['recorrentes']) || $rec): ?>
    <a class="k-rec" href="<?= h($linkDia('recorrentes')) ?>" <?= $rec?'aria-current="page"':'' ?>><?= icone('sync') ?> Recorrentes <span class="k-count"><?= count($agenda['recorrentes'] ?? []) ?></span></a>
  <?php endif; ?>
</div>
<?php if (!$lista): ?>
  <div class="k-empty"><?= icone('agenda') ?><p><?= $rec?'Sem demandas recorrentes nesta semana.':'Nenhuma demanda para este dia.' ?></p></div>
<?php else: ?>
<div class="board">
<?php foreach($etapas as $k=>$nome): ?>
<section data-col="<?= $k ?>"><h2><?= h($nome) ?> <span><?= count($lista[$k]??[]) ?></span></h2>
<?php foreach($lista[$k]??[] as $d): ?>
<form class="ticket" action="<?= h($linkDia($dia)) ?>" method="post" draggable="true">
<?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$d['id'] ?>"><input type="hidden" name="de" value="<?= $k ?>">
<?php if ($d['marcador']): ?><small><?= chip_marcador($d['marcador']) ?></small><?php endif; ?>
<a href="demanda.php?semana=<?= semana_painel() ?>&amp;id=<?= (int)$d['id'] ?>"><?= h($d['titulo']) ?></a>
<?php if($d['prazo']): ?><small class="<?= $d['prazo']<hoje() && $k!='concluida'?'vencido':'' ?>">Prazo <?= h(data_br($d['prazo'])) ?></small><?php endif; ?>
<progress max="100" value="<?= (int)$d['progresso'] ?>"></progress>
<div><select aria-label="Etapa de <?= h($d['titulo']) ?>" name="status"><?php foreach($etapas as $v=>$n): ?><option value="<?= $v ?>" <?= $k===$v?'selected':'' ?>><?= h($n) ?></option><?php endforeach; ?></select><button class="btn" name="op" value="mover">Mover</button></div>
<div><small><?= sprintf('%02d:%02d:%02d',intdiv($d['segundos'],3600),intdiv($d['segundos'],60)%60,$d['segundos']%60) ?></small>
<?php if($k!=='concluida'): ?><button class="btn" name="op" value="iniciar">▶ Foco</button><?php endif; ?></div>
</form>
<?php endforeach; ?>
</section>
<?php endforeach; ?>
</div>
<?php endif; ?>
<?php rodape(); ?>
