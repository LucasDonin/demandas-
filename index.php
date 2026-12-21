<?php
require __DIR__ . '/lib/bootstrap.php';
exigir_login();


$db = db();
$eu = eu();
// Mural pessoal independente das semanas e da importação da planilha.
header('Cache-Control: no-store');
$db->exec("CREATE TABLE IF NOT EXISTS postits (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    dono TEXT NOT NULL, chave TEXT NOT NULL, texto TEXT NOT NULL,
    cor INTEGER NOT NULL DEFAULT 0, versao INTEGER NOT NULL DEFAULT 1,
    arquivado INTEGER NOT NULL DEFAULT 0, atualizado_em TEXT NOT NULL,
    UNIQUE(dono,chave)
)");
// Uma única cópia do bloco antigo. O registro de origem fica preservado.
if ($db->query("SELECT 1 FROM sqlite_master WHERE type='table' AND name='notas_painel'")->fetchColumn()) {
    $db->prepare("INSERT OR IGNORE INTO postits(dono,chave,texto,atualizado_em)
        SELECT dono,'legado',texto,COALESCE(atualizado_em,?) FROM notas_painel
        WHERE dono=? AND length(trim(texto))>0
          AND NOT EXISTS (SELECT 1 FROM postits WHERE dono=notas_painel.dono AND chave='legado')")->execute([agora(),$eu]);
}
function mural_json(array $dados, int $status=200): never {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($dados,JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}
$consultaMural = $db->prepare('SELECT id,texto,cor,versao,arquivado,atualizado_em FROM postits WHERE dono=? ORDER BY id DESC');
if ($_SERVER['REQUEST_METHOD']==='POST') {
    if (empty($_SESSION['csrf'])) mural_json([],403);
    csrf_check();
    $op=$_POST['op'] ?? '';
    $id=filter_var($_POST['id'] ?? 0,FILTER_VALIDATE_INT);
    $versao=filter_var($_POST['versao'] ?? 0,FILTER_VALIDATE_INT);
    $texto=$_POST['texto'] ?? '';
    $cor=filter_var($_POST['cor'] ?? 0,FILTER_VALIDATE_INT);
    $chave=$_POST['chave'] ?? '';
    if (!in_array($op,['criar','editar','arquivar','restaurar'],true)) mural_json([],422);
    if ($op!=='criar' && (!$id || !$versao)) mural_json([],422);
    if ($op==='criar' || $op==='editar') {
        if (!is_string($texto) || !mb_check_encoding($texto,'UTF-8') || trim($texto)==='' || mb_strlen($texto)>20000 ||
            $cor===false || $cor<0 || $cor>3) mural_json([],422);
        $texto=str_replace("\r\n","\n",$texto);
    }
    if ($op==='criar') {
        if (!is_string($chave) || !preg_match('/^[a-f0-9]{32}$/D',$chave)) mural_json([],422);
        $st=$db->prepare('INSERT OR IGNORE INTO postits(dono,chave,texto,cor,atualizado_em) VALUES (?,?,?,?,?)');
        $st->execute([$eu,$chave,$texto,$cor,agora()]);
        if (!$st->rowCount()) {
            $repetido=$db->prepare('SELECT 1 FROM postits WHERE dono=? AND chave=? AND texto=? AND cor=?');
            $repetido->execute([$eu,$chave,$texto,$cor]);
            if (!$repetido->fetchColumn()) mural_json([],409);
        }
    } else {
        if ($op==='editar') {
            $st=$db->prepare('UPDATE postits SET texto=?,cor=?,atualizado_em=?,versao=versao+1 WHERE dono=? AND id=? AND versao=? AND arquivado=0');
            $st->execute([$texto,$cor,agora(),$eu,$id,$versao]);
        } else {
            $st=$db->prepare('UPDATE postits SET arquivado=?,versao=versao+1 WHERE dono=? AND id=? AND versao=?');
            $st->execute([$op==='arquivar'?1:0,$eu,$id,$versao]);
        }
        if (!$st->rowCount()) mural_json([],409);
    }
    $consultaMural->execute([$eu]);
    mural_json(['notas'=>$consultaMural->fetchAll()]);
}
$consultaMural->execute([$eu]);
$notasGerais=$consultaMural->fetchAll();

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

<section class="card mural" aria-labelledby="mural-titulo">
  <div class="mural-cab">
    <h2 id="mural-titulo"><?= icone('nota') ?> Anotações gerais <span class="count" id="mural-total"></span></h2>
    <button type="button" id="mural-arquivo" hidden></button>
  </div>
  <form id="mural-form">
    <textarea id="texto-gerais" name="texto" rows="2" maxlength="20000" required aria-label="Texto do post-it" placeholder="Anote uma ideia, um link ou um lembrete…"></textarea>
    <div class="mural-base">
      <div class="mural-cores" role="group" aria-label="Cor do post-it">
        <button type="button" class="papel-0" aria-label="Amarelo" title="Amarelo" aria-pressed="true"></button>
        <button type="button" class="papel-1" aria-label="Verde" title="Verde" aria-pressed="false"></button>
        <button type="button" class="papel-2" aria-label="Azul" title="Azul" aria-pressed="false"></button>
        <button type="button" class="papel-3" aria-label="Rosa" title="Rosa" aria-pressed="false"></button>
      </div>
      <div class="mural-botoes">
        <button type="button" id="mural-cancelar" hidden>Cancelar edição</button>
        <button type="submit" class="btn btn-lime" id="mural-salvar" disabled>Salvar</button>
      </div>
    </div>
  </form>
  <small class="muted" id="mural-aviso" role="status"></small>
  <div id="mural-lista"></div>
</section>
<style>
.mural-cab,.mural-base,.mural-botoes,.mural-cores,.mural-rodape{display:flex;align-items:center;gap:10px;flex-wrap:wrap}
.mural-cab,.mural-base,.mural-rodape{justify-content:space-between}
.mural-cab{margin-bottom:14px}
.mural h2{margin:0}
#mural-form{border:1px solid var(--line);background:var(--panel-2);border-radius:14px;overflow:hidden}
#mural-form:focus-within{border-color:var(--lime)}
#texto-gerais{resize:vertical;min-height:65px;border:none;border-radius:0;background:transparent}
.mural-base{padding:6px 12px 10px}
.mural button:not(.btn){cursor:pointer;color:var(--muted);font:inherit;font-weight:600;font-size:13px;border:none;padding:4px;background:none}
.mural button:not(.btn):hover{color:var(--text)}
.mural .btn{padding:8px 22px;font-size:13px}
.mural button:disabled{opacity:.5;cursor:default}
.papel-0{--papel:#ffe88d}.papel-1{--papel:#c9ed9c}.papel-2{--papel:#b9ddff}.papel-3{--papel:#ffbfcd}
.mural .mural-cores button{background:var(--papel);border-radius:50%;width:21px;height:21px;padding:0;color:#191b17}
.mural-cores button[aria-pressed=true]{outline:1px solid var(--papel);outline-offset:3px}
.mural-cores button[aria-pressed=true]:before{content:'✓';color:#1c2016;font-weight:800}
.mural .mural-cores button:focus-visible{outline:2px solid white;outline-offset:3px}
#mural-aviso:not(:empty){display:block;margin-top:10px}
#mural-aviso.erro{color:var(--red)}
#mural-lista:not(:empty){display:grid;grid-template-columns:repeat(auto-fill,minmax(min(100%,220px),1fr));gap:14px;margin-top:16px}
.bilhete{background:var(--papel);color:#1f251e;padding:16px;min-height:148px;display:flex;flex-direction:column;justify-content:space-between;border-radius:5px 5px 18px 5px;box-shadow:0 5px 10px #0002;min-width:0}
.bilhete p{white-space:pre-wrap;overflow-wrap:anywhere;margin:0 0 18px;font-size:15px;font-weight:600;line-height:1.5;max-height:260px;overflow:auto;color:inherit}
.mural-rodape{border-top:1px solid #1c201621;padding-top:8px;gap:4px;color:#232623b8}
.mural-rodape time{font-size:11px;margin-right:auto}
.mural .bilhete button:not(.btn){color:#202820;font-size:12px}
.mural .bilhete button:hover{text-decoration:underline}
</style>
<script>
(() => {
  const get=id=>document.getElementById(id);
  const campo=get('texto-gerais'),form=get('mural-form'),salvar=get('mural-salvar'),
    cancelar=get('mural-cancelar'),arquivo=get('mural-arquivo'),aviso=get('mural-aviso'),lista=get('mural-lista');
  const cores=Array.from(form.querySelectorAll('.mural-cores button'));
  const token=<?= json_encode(csrf_token()) ?>;
  let notas=<?= json_encode($notasGerais,JSON_HEX_TAG|JSON_HEX_AMP|JSON_INVALID_UTF8_SUBSTITUTE) ?>;
  let cor=0,editando=null,enviando=false,arquivadas=false,ultima=null;
  const pendente=()=>enviando || (editando ? (campo.value!==editando.texto || cor!==+editando.cor) : campo.value.length>0);
  function mensagem(texto,erro=false){aviso.textContent=texto;aviso.classList.toggle('erro',erro)}
  function atualizar(){
    campo.dataset.pendente=pendente()?'1':'0';
    salvar.disabled=enviando || !campo.value.trim() || (!!editando && !pendente());
    salvar.textContent=enviando?'Salvando…':editando?'Salvar alterações':'Salvar';
    cancelar.hidden=!editando;
    campo.readOnly=enviando;
    for(const b of document.querySelectorAll('.mural button:not(#mural-salvar)')) b.disabled=enviando;
    cores.forEach((b,i)=>b.setAttribute('aria-pressed',String(i===cor)));
  }
  function limpar(){editando=null;campo.value='';cor=0;ultima=null;atualizar()}
  function botao(rotulo,acao){
    const b=document.createElement('button');b.type='button';b.textContent=rotulo;
    b.addEventListener('click',acao);return b;
  }
  function editar(n){
    if(pendente() && !confirm('Descartar o texto em edição para abrir este post-it?'))return;
    editando=n;campo.value=n.texto;cor=+n.cor;atualizar();mensagem('Editando post-it');campo.focus();
  }
  function render(){
    const ativos=notas.filter(n=>!+n.arquivado).length;
    if(ativos===notas.length)arquivadas=false;
    get('mural-total').textContent=String(ativos);
    arquivo.hidden=ativos===notas.length;
    arquivo.textContent=arquivadas?'Voltar ao mural':'Arquivados ('+(notas.length-ativos)+')';
    lista.replaceChildren();
    for(const n of notas){
      if(!!+n.arquivado!==arquivadas)continue;
      const card=document.createElement('article'),p=document.createElement('p'),rodape=document.createElement('footer'),data=document.createElement('time');
      card.className='bilhete papel-'+n.cor;p.textContent=n.texto;
      rodape.className='mural-rodape';data.dateTime=n.atualizado_em.replace(' ','T');
      data.textContent=n.atualizado_em.slice(8,10)+'/'+n.atualizado_em.slice(5,7)+' · '+n.atualizado_em.slice(11,16);
      rodape.append(data);
      if(!arquivadas)rodape.append(botao('Editar',()=>editar(n)));
      rodape.append(botao(arquivadas?'Restaurar':'Arquivar',()=>enviar(arquivadas?'restaurar':'arquivar',n)));
      card.append(p,rodape);lista.append(card);
    }
    atualizar();
  }
  async function enviar(op,n){
    if(enviando)return;
    const gravar=op==='criar'||op==='editar';
    if(gravar && !campo.value.trim())return;
    if(!gravar && editando && editando.id===n.id){mensagem('Conclua ou cancele a edição antes de arquivar.',true);return}
    const dados=new URLSearchParams({_t:token,op,id:n?.id??0,versao:n?.versao??0});
    if(gravar){
      dados.set('texto',campo.value);dados.set('cor',cor);
      if(op==='criar'){
        if(!ultima || ultima.texto!==campo.value || ultima.cor!==cor){
          const chave=Array.from(crypto.getRandomValues(new Uint8Array(16)),x=>x.toString(16).padStart(2,'0')).join('');
          ultima={texto:campo.value,cor,chave};
        }
        dados.set('chave',ultima.chave);
      }
    }
    enviando=true;atualizar();mensagem('Salvando…');
    const abortar=new AbortController(),prazo=setTimeout(()=>abortar.abort(),15000);
    try{
      const r=await fetch('index.php',{method:'POST',body:dados,redirect:'manual',signal:abortar.signal});
      if(r.type==='opaqueredirect'||r.status===403){mensagem('Sessão expirada. Copie seu texto antes de entrar novamente.',true);return}
      if(r.status===409){mensagem('Este post-it mudou em outra aba. Copie seu texto e recarregue o painel.',true);return}
      if(!r.ok)throw Error();
      const result=await r.json();if(!Array.isArray(result.notas))throw Error();
      notas=result.notas;
      if(gravar){limpar();arquivadas=false}
      if(op==='restaurar')arquivadas=false;
      render();mensagem(({criar:'Post-it salvo.',editar:'Post-it atualizado.',arquivar:'Post-it arquivado.',restaurar:'Post-it restaurado.'})[op]);
    }catch{mensagem('Não foi possível salvar. Tente novamente.',true)}
    finally{clearTimeout(prazo);enviando=false;atualizar()}
  }
  form.addEventListener('submit',e=>{e.preventDefault();enviar(editando?'editar':'criar',editando)});
  campo.addEventListener('input',()=>{mensagem('');atualizar()});
  campo.addEventListener('keydown',e=>{if((e.metaKey||e.ctrlKey)&&['s','Enter'].includes(e.key)){e.preventDefault();if(!salvar.disabled)form.requestSubmit()}});
  cores.forEach((b,i)=>b.addEventListener('click',()=>{cor=i;atualizar()}));
  cancelar.addEventListener('click',()=>{limpar();mensagem('')});
  arquivo.addEventListener('click',()=>{arquivadas=!arquivadas;mensagem('');render()});
  window.addEventListener('beforeunload',e=>{if(pendente()){e.preventDefault();e.returnValue=''}});
  render();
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
