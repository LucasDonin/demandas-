// Confirmações, edição de anotações e textareas que crescem sozinhas.
document.addEventListener('click', function (e) {
  var c = e.target.closest('[data-confirma]');
  if (c && !confirm(c.getAttribute('data-confirma'))) { e.preventDefault(); return; }
  var ed = e.target.closest('[data-editar]');
  if (ed) {
    var n = ed.closest('.nota');
    n.querySelector('.nota-corpo').hidden = true;
    var f = n.querySelector('.nota-edit'); f.hidden = false;
    var t = f.querySelector('textarea'); cresce(t); t.focus();
  }
  var ca = e.target.closest('[data-cancelar]');
  if (ca) {
    var n2 = ca.closest('.nota');
    n2.querySelector('.nota-corpo').hidden = false;
    n2.querySelector('.nota-edit').hidden = true;
  }
});
function cresce(t) { t.style.height = 'auto'; t.style.height = (t.scrollHeight + 2) + 'px'; }
document.querySelectorAll('textarea[data-auto]').forEach(function (t) {
  cresce(t);
  t.addEventListener('input', function () { cresce(t); var f = t.closest('form'); if (f) f.classList.add('sujo'); });
  t.addEventListener('keydown', function (e) { if ((e.ctrlKey || e.metaKey) && e.key === 'Enter') t.form.requestSubmit(); });
});
var drop = document.querySelector('.drop input');
if (drop) drop.addEventListener('change', function () { if (drop.files[0]) drop.nextElementSibling.textContent = drop.files[0].name; });

let ticket;
document.querySelectorAll('.ticket').forEach(el=>{
  el.ondragstart=e=>{ticket=el;e.dataTransfer.setData('text/plain',el.elements.id.value)};
  el.ondragend=()=>{ticket=null;document.querySelectorAll('.over').forEach(c=>c.classList.remove('over'))};
});
document.querySelectorAll('[data-col]').forEach(col=>{
  col.ondragover=e=>{if(ticket){e.preventDefault();col.classList.add('over')}};
  col.ondragleave=e=>{if(!col.contains(e.relatedTarget))col.classList.remove('over')};
  col.ondrop=e=>{
    e.preventDefault();
    if(!ticket)return;
    ticket.elements.namedItem('status').value=col.dataset.col;
    ticket.requestSubmit(ticket.querySelector('[value=mover]'));
  };
});
document.querySelectorAll('[data-tempo]').forEach(el=>{
  const start=Date.now()-Number(el.dataset.tempo)*1000;
  const tick=()=>{const s=Math.floor((Date.now()-start)/1000);el.textContent=[Math.floor(s/3600),Math.floor(s/60)%60,s%60].map(n=>String(n).padStart(2,'0')).join(':')};
  tick();setInterval(tick,1000);
});
document.addEventListener('keydown',e=>{
  if((e.ctrlKey||e.metaKey)&&e.key.toLowerCase()==='k'&&document.querySelector('.busca input[name=q]')){
    e.preventDefault();document.querySelector('.busca input[name=q]').focus();
  }
});
