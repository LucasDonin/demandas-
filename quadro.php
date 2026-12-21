<?php
require __DIR__.'/lib/bootstrap.php';
exigir_login();
$db = db();
$etapas = ['nova'=>'A fazer','andamento'=>'Em produção','aguardando'=>'Em aprovação','ajustes'=>'Ajustes','concluida'=>'Entregue'];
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
    voltar(em_semana('quadro.php'));
}
preparar_pauta();
$q=$db->prepare("SELECT d.*, COALESCE((SELECT SUM(COALESCE(fim,?)-inicio) FROM tempos WHERE demanda_id=d.id),0) segundos FROM pauta d WHERE responsavel=? AND (origem='manual' OR na_planilha=1) AND status!='cancelada' ORDER BY CASE d.marcador WHEN 'Prioridade I' THEN 0 WHEN 'Prioridade II' THEN 1 WHEN 'Atrasado' THEN 2 WHEN 'Postergado' THEN 4 ELSE 3 END,prioridade='alta' DESC, prazo IS NULL, prazo, atualizado_em DESC");
$q->execute([time(),eu()]);
$lista=[];
foreach($q as $d) $lista[$d['status']][]=$d;
cabecalho('Kanban','quadro');
?>
<div class="page-head"><div><h1>Meu quadro</h1><p class="muted"><?= h(eu()) ?> · Prioridade I e II aparecem primeiro. Arraste para mudar a etapa.</p></div></div>
<?php navegar_semana(); ?>
<?php if(!$lista): ?><p class="vazio">Ainda não há demandas para esta semana.</p><?php endif; ?>
<div class="board">
<?php foreach($etapas as $k=>$nome): ?>
<section data-col="<?= $k ?>"><h2><?= h($nome) ?> <span><?= count($lista[$k]??[]) ?></span></h2>
<?php foreach($lista[$k]??[] as $d): ?>
<form class="ticket" method="post" draggable="true">
<?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$d['id'] ?>"><input type="hidden" name="de" value="<?= $k ?>">
<small><?= h(data_br($d['primeira_data'],true)) ?><?= $d['primeira_data']!==$d['ultima_data'] ? ' a '.h(data_br($d['ultima_data'],true)) : '' ?> · <?= chip_marcador($d['marcador']) ?></small>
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
<?php rodape(); ?>
