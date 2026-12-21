<?php
require __DIR__ . '/lib/bootstrap.php';
exigir_login();


$db = db();
$eu = eu();
// Bloco pessoal do painel, independente das ocorrências da sprint.
$db->exec("CREATE TABLE IF NOT EXISTS notas_painel (
    dono TEXT PRIMARY KEY, texto TEXT NOT NULL DEFAULT '',
    versao INTEGER NOT NULL DEFAULT 0, atualizado_em TEXT
)");
$db->prepare('INSERT OR IGNORE INTO notas_painel (dono) VALUES (?)')->execute([$eu]);
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    if (empty($_SESSION['csrf'])) { http_response_code(403); exit('{}'); }
    csrf_check();
    $texto = $_POST['texto'] ?? null;
    $versao = filter_var($_POST['versao'] ?? null, FILTER_VALIDATE_INT);
    if (!is_string($texto) || !mb_check_encoding($texto, 'UTF-8') || mb_strlen($texto)>20000 || $versao===false || $versao<0) {
        http_response_code(422); exit('{}');
    }
    $hora = agora();
    $salvar = $db->prepare('UPDATE notas_painel SET texto=?, atualizado_em=?, versao=versao+1 WHERE dono=? AND versao=?');
    $salvar->execute([str_replace("\r\n","\n",$texto), $hora, $eu, $versao]);
    if ($salvar->rowCount() !== 1) { http_response_code(409); exit('{}'); }
    echo json_encode(['versao'=>$versao+1,'hora'=>data_hora_br($hora)]);
    exit;
}
$lerNota=$db->prepare('SELECT * FROM notas_painel WHERE dono=?');
$lerNota->execute([$eu]);
$notaPainel=$lerNota->fetch();

$hoje = hoje();
$seg = semana_painel();
preparar_pauta();
$atual = $seg===segunda_de($hoje);
$abertos = "'" . implode("','", STATUS_ABERTOS) . "'";
$q = fn(string $sql, array $p = []) => (function () use ($db, $sql, $p) { $s = $db->prepare($sql); $s->execute($p); return $s; })();

$nAbertas   = (int) $q("SELECT COUNT(*) FROM pauta WHERE responsavel = ? AND (origem='manual' OR na_planilha=1) AND status IN ($abertos)", [$eu])->fetchColumn();
$nAndamento = (int) $q("SELECT COUNT(*) FROM pauta WHERE responsavel = ? AND (origem='manual' OR na_planilha=1) AND status = 'andamento'", [$eu])->fetchColumn();
$nAguard    = (int) $q("SELECT COUNT(*) FROM pauta WHERE responsavel = ? AND (origem='manual' OR na_planilha=1) AND status = 'aguardando'", [$eu])->fetchColumn();
$nSemana = (int)$q("SELECT COUNT(*) FROM pauta WHERE status <> 'cancelada'")->fetchColumn();
$nSemanaOk = (int)$q("SELECT COUNT(*) FROM pauta WHERE status='concluida'")->fetchColumn();
$pct = $nSemana ? (int) round($nSemanaOk * 100 / $nSemana) : 0;

$deHoje = $q(sql_demandas("d.responsavel = ? AND (d.origem='manual' OR d.na_planilha=1) AND (d.id IN (SELECT demanda_id FROM ocorrencias WHERE data = ?) OR (d.origem='manual' AND d.primeira_data=?) OR d.prazo = ?) AND d.status <> 'cancelada'", "d.status IN ('concluida','cancelada'), CASE d.marcador WHEN 'Prioridade I' THEN 0 WHEN 'Prioridade II' THEN 1 WHEN 'Atrasado' THEN 2 WHEN 'Postergado' THEN 4 ELSE 3 END, d.titulo"), [$eu, $hoje, $hoje, $hoje])->fetchAll();
if (!$atual) $deHoje=$q(sql_demandas("d.status <> 'cancelada'",'d.primeira_data, d.titulo'))->fetchAll();
$atrasadas = $q(sql_demandas("d.responsavel = ? AND (d.origem = 'manual' OR d.na_planilha=1) AND d.status IN ($abertos) AND ((d.prazo IS NOT NULL AND d.prazo < ?) OR (d.prazo IS NULL AND d.ultima_data IS NOT NULL AND d.ultima_data < ?))", 'COALESCE(d.prazo, d.ultima_data)'), [$eu, $hoje, $hoje])->fetchAll();
$prior = $q(sql_demandas("d.responsavel = ? AND (d.origem = 'manual' OR d.na_planilha=1) AND d.status IN ($abertos) AND (d.marcador IN ('Prioridade I','Prioridade II','Atrasado') OR d.prioridade = 'alta')", "CASE d.marcador WHEN 'Prioridade I' THEN 0 WHEN 'Prioridade II' THEN 1 WHEN 'Atrasado' THEN 2 WHEN 'Postergado' THEN 4 ELSE 3 END, d.ultima_data DESC"), [$eu])->fetchAll();
$ativ = $q("SELECT h.*,d.titulo FROM historico h JOIN pauta d ON d.id=h.demanda_id WHERE h.criado_em>=? AND h.criado_em<? ORDER BY h.id DESC LIMIT 8", [$seg,mais_dias($seg,7)])->fetchAll();

// tira de dias da semana
$porDia = [];
foreach ($q("SELECT o.data, COUNT(DISTINCT d.id) n, COUNT(DISTINCT CASE WHEN d.status='concluida' THEN d.id END) ok FROM ocorrencias o JOIN pauta d ON d.id = o.demanda_id WHERE d.responsavel = ? AND o.semana = ? AND d.status <> 'cancelada' AND o.data IS NOT NULL GROUP BY o.data", [$eu, $seg]) as $r) $porDia[$r['data']] = $r;
foreach ($q("SELECT primeira_data data,status FROM pauta WHERE origem='manual' AND status<>'cancelada'") as $r) {
    $dia=$r['data'];
    $porDia[$dia] ??= ['n'=>0,'ok'=>0];
    $porDia[$dia]['n']++;
    if ($r['status']==='concluida') $porDia[$dia]['ok']++;
}
$aus = [];
foreach ($q("SELECT data, texto FROM ausencias WHERE responsavel = ? AND semana = ?", [$eu, $seg]) as $r) $aus[$r['data']] = $r['texto'];

$hora = (int) date('G');
$saud = $hora < 12 ? 'Bom dia' : ($hora < 18 ? 'Boa tarde' : 'Boa noite');
cabecalho('Painel', 'painel');
?>
<div class="page-head">
  <div><p class="muted"><?= h(DIAS_LONGOS[(int) date('w')]) ?>, <?= h(data_br($hoje)) ?></p><h1><?= h($saud) ?>, <?= h($eu) ?></h1></div>
</div>

<?php navegar_semana(); ?>
<div class="grid hero">
  <section class="card card-lime">
    <div class="lime-top"><span class="tag-dark">Progresso semanal</span><a class="tag-dark" href="agenda.php?semana=<?= $seg ?>">Abrir agenda</a></div>
    <div class="lime-body">
      <div><div class="big"><?= $pct ?>%</div><div>da semana concluída</div><div class="lime-sub"><?= $nSemanaOk ?> de <?= $nSemana ?> demandas</div></div>
      <div class="ring" style="--p:<?= $pct ?>"></div>
    </div>
    <div class="bar bar-dark"><i style="width:<?= $pct ?>%"></i></div>
  </section>
  <a class="card stat" href="demandas.php?semana=<?= $seg ?>"><span class="stat-ico"><?= icone('minhas') ?></span><div class="big"><?= $nAbertas ?></div><div class="muted">em aberto</div></a>
  <a class="card stat" href="demandas.php?semana=<?= $seg ?>&amp;status=andamento"><span class="stat-ico"><?= icone('relogio') ?></span><div class="big"><?= $nAndamento ?></div><div class="muted">em andamento</div></a>
  <a class="card stat" href="demandas.php?semana=<?= $seg ?>&amp;status=aguardando"><span class="stat-ico"><?= icone('pausa') ?></span><div class="big"><?= $nAguard ?></div><div class="muted">aguardando</div></a>
</div>

<div class="dias">
  <?php for ($i = 0; $i < 5; $i++): $d = mais_dias($seg, $i); $r = $porDia[$d] ?? null; ?>
    <a class="dia <?= $d === $hoje ? 'on' : '' ?>" href="agenda.php?semana=<?= h($seg) ?>#d<?= $i ?>">
      <span class="dia-nome"><?= h(DIAS_CURTOS[$i + 1]) ?></span>
      <span class="dia-num"><?= date('d', strtotime($d)) ?></span>
      <span class="dia-info"><?php if (isset($aus[$d])): ?><?= h($aus[$d]) ?><?php elseif ($r): ?><?= (int) $r['ok'] ?>/<?= (int) $r['n'] ?> feitas<?php else: ?>livre<?php endif; ?></span>
    </a>
  <?php endfor; ?>
</div>

<section class="card gerais" aria-labelledby="titulo-gerais">
  <div class="gerais-top">
    <h2 id="titulo-gerais"><?= icone('nota') ?> Anotações gerais</h2>
    <div class="gerais-acoes">
      <small class="muted" id="estado-gerais" role="status"><?= $notaPainel['atualizado_em'] ? 'Salvo '.h(data_hora_br($notaPainel['atualizado_em'])) : 'Salvamento automático' ?></small>
      <button class="btn btn-lime" type="button" id="salvar-gerais" disabled>Salvar</button>
    </div>
  </div>
  <textarea rows="3" id="texto-gerais" aria-labelledby="titulo-gerais" maxlength="20000"
    data-versao="<?= (int)$notaPainel['versao'] ?>" data-token="<?= h(csrf_token()) ?>"
    placeholder="Lembretes, ideias, links e assuntos para acompanhar…"><?= "\n".h($notaPainel['texto']) ?></textarea>
</section>
<style>
.gerais-top,.gerais-acoes{display:flex;align-items:center;gap:12px;flex-wrap:wrap}
.gerais-top{justify-content:space-between;margin-bottom:12px}
.gerais-top h2{margin:0}
.gerais-acoes{margin-left:auto;justify-content:flex-end}
.gerais-acoes button{font-size:13px;padding:7px 15px}
.gerais-acoes button:disabled{background:var(--panel-3);color:var(--muted);cursor:default}
.gerais small.erro{color:var(--red)}
.gerais textarea{min-height:88px;resize:vertical;border-color:var(--line)}
.gerais textarea:focus{border-color:var(--lime)}
</style>
<script>
(() => {
  const campo=document.getElementById('texto-gerais'), botao=document.getElementById('salvar-gerais');
  const estado=document.getElementById('estado-gerais');
  let salvo=campo.defaultValue, versao=Number(campo.dataset.versao), enviando=false, espera, conflito=false;
  let ultimo=estado.textContent;
  function mostrar(msg,erro=false) {
    estado.textContent=msg;
    estado.classList.toggle('erro',erro);
    botao.disabled=enviando || conflito || campo.value===salvo;
    campo.dataset.pendente=(enviando || campo.value!==salvo) ? '1' : '0';
  }
  function agendar(){
    clearTimeout(espera);
    if (conflito || enviando) return;
    if (campo.value===salvo) return mostrar(ultimo);
    mostrar('Alterações pendentes');
    espera=setTimeout(gravar,800);
  }
  async function gravar(){
    clearTimeout(espera);
    if (enviando || conflito || campo.value===salvo) return;
    const texto=campo.value;
    enviando=true;
    mostrar('Salvando…');
    const abortar=new AbortController();
    const prazo=setTimeout(()=>abortar.abort(),15000);
    let erro='';
    try {
      const r=await fetch('index.php',{method:'POST',redirect:'manual',signal:abortar.signal,
        body:new URLSearchParams({_t:campo.dataset.token,versao:String(versao),texto})});
      if (r.status===409) {
        conflito=true;
        erro='Outra aba salvou uma versão. Copie seu texto antes de recarregar.';
      } else if (r.status===403 || r.type==='opaqueredirect') {
        erro='Sessão expirada. Copie o texto e entre novamente.';
      } else {
        if (!r.ok) throw Error();
        const resposta=await r.json();
        if (resposta.versao!==versao+1) throw Error();
        salvo=texto;
        versao=resposta.versao;
        ultimo='Salvo '+resposta.hora;
      }
    } catch(e) { erro='Não foi possível salvar. Tente de novo.'; }
    finally { clearTimeout(prazo); enviando=false; }
    if (erro) mostrar(erro,true);
    else agendar();
  }
  campo.addEventListener('input',agendar);
  campo.addEventListener('blur',gravar);
  campo.addEventListener('keydown',e=>{
    if ((e.ctrlKey||e.metaKey) && ['s','Enter'].includes(e.key)) { e.preventDefault(); gravar(); }
  });
  botao.addEventListener('click',gravar);
  document.addEventListener('visibilitychange',()=>{if(document.hidden) gravar()});
  window.addEventListener('beforeunload',e=>{
    if(enviando || campo.value!==salvo){e.preventDefault();e.returnValue='';}
  });
  agendar();
})();
</script>

<div class="grid g2">
  <section class="card">
    <h2><?= icone('agenda') ?> <?= $atual ? "Para hoje" : "Pauta da semana" ?> <span class="count"><?= count($deHoje) ?></span></h2>
    <?php if (isset($aus[$hoje])): ?><p class="muted">Hoje está marcado como <?= h($aus[$hoje]) ?> na planilha.</p><?php endif; ?>
    <?php if (!$deHoje): ?><p class="vazio"><?= $atual ? 'Nada agendado para hoje.' : 'Sem demandas nesta semana.' ?></p><?php endif; ?>
    <div class="rows"><?php foreach ($deHoje as $d) echo linha_demanda($d); ?></div>
  </section>
  <section class="card">
    <h2><?= icone('fogo') ?> Prioridades e atrasos <span class="count"><?= count($prior) ?></span></h2>
    <?php if (!$prior): ?><p class="vazio">Nenhuma prioridade em aberto.</p><?php endif; ?>
    <div class="rows"><?php foreach (array_slice($prior, 0, 8) as $d) echo linha_demanda($d); ?></div>
  </section>
  <section class="card">
    <h2><?= icone('alerta') ?> Ficaram para trás <span class="count"><?= count($atrasadas) ?></span></h2>
    <p class="muted small">Em aberto e com a última data na planilha (ou o prazo) já passada.</p>
    <?php if (!$atrasadas): ?><p class="vazio">Nada pendente de dias anteriores.</p><?php endif; ?>
    <div class="rows"><?php foreach (array_slice($atrasadas, 0, 8) as $d) echo linha_demanda($d); ?></div>
    <?php if (count($atrasadas) > 8): ?><a class="mais" href="demandas.php?semana=<?= $seg ?>&amp;filtro=atrasadas">Ver todas</a><?php endif; ?>
  </section>
  <section class="card">
    <h2><?= icone('hist') ?> Últimas alterações</h2>
    <?php if (!$ativ): ?><p class="vazio">Sem movimentações ainda.</p><?php endif; ?>
    <ul class="timeline">
      <?php foreach ($ativ as $a): ?>
        <li class="tl-<?= h($a['tipo']) ?>"><a href="demanda.php?semana=<?= $seg ?>&amp;id=<?= (int) $a['demanda_id'] ?>"><strong><?= h($a['titulo']) ?></strong></a><span><?= h($a['descricao']) ?></span><small class="muted"><?= h($a['autor']) ?> · <?= h(data_hora_br($a['criado_em'])) ?></small></li>
      <?php endforeach; ?>
    </ul>
  </section>
</div>
<?php rodape();
