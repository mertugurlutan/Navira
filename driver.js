// Driver web page (moved out of driver.html for the Content-Security-Policy).
requireRole('driver');
let S = { jobs: [], drivers: [], vehicles: [] }, me = SESSION.driverId, seen = new Set();
const $ = id => document.getElementById(id);
$('co').textContent = SESSION.tenantName; $('logout').onclick = e => { e.preventDefault(); logout(); };
const NEXT = { accepted: ['on_the_way', 'Yola çıktım'], on_the_way: ['arrived', 'Varış noktasına geldim'], arrived: ['picked_up', 'Yolcuyu aldım'], picked_up: ['completed', 'Transferi tamamla'] };

$('date').textContent = new Date().toLocaleDateString('tr-TR', { weekday: 'long', day: 'numeric', month: 'long' });

function card(j) {
  const nx = NEXT[j.status];
  return `<article class="jc ${j.status === 'assigned' ? 'new' : ''}">
    <div class="row-between"><strong>${esc(j.code)}</strong>${badge(j.status)}</div>
    <div class="times"><div class="tb"><small>Alış saati</small><strong>${j.pt}</strong></div><div class="tb dl"><small>En geç bırakış</small><strong>${j.dl}</strong></div></div>
    <div class="route"><div class="stop"><small class="mute">Nereden</small><div>${esc(j.from)}</div>${navLinks(j.from, j.fromC)}</div>
      <div class="stop e"><small class="mute">Nereye</small><div>${esc(j.to)}</div>${navLinks(j.to, j.toC)}</div></div>
    <div class="mute">${esc(j.name)} · ${j.pax} kişi${j.flight ? ' · ' + esc(j.flight) : ''}${j.phone ? ` · <a href="tel:${esc(j.phone.replace(/\s/g, ''))}">Ara</a>` : ''}</div>
    ${j.status === 'assigned' ? `<div class="grid2"><button class="btn ghost big" data-a="reject" data-id="${j.id}">Reddet</button><button class="btn big" data-a="accept" data-id="${j.id}">Kabul et</button></div>` : ''}
    ${nx ? `<button class="btn big" data-a="${nx[0]}" data-id="${j.id}">${nx[1]}</button>` : ''}
    ${j.status === 'arrived' ? `<button class="btn ghost" data-a="no_show" data-id="${j.id}">Yolcu gelmedi</button>` : ''}
  </article>`;
}
async function render(silent) {
  try { S = await load(); } catch (error) { $('list').innerHTML = `<div class="empty">${esc(error.message)}</div>`; return; }
  if (!S.drivers.some(x => x.id === me)) return logout();
  const d = S.drivers.find(x => x.id === me);
  if (!d) { $('hello').textContent = 'Şoför yok'; $('list').innerHTML = '<div class="empty">Önce operasyon panelinden şoför ekleyin.</div>'; return; }
  $('hello').textContent = 'Merhaba, ' + d.name.split(' ')[0];
  const mine = S.jobs.filter(j => j.driver === me).sort((a, b) => a.pt.localeCompare(b.pt));
  const open = mine.filter(j => !['completed', 'cancelled', 'rejected', 'no_show'].includes(j.status)), done = mine.filter(j => ['completed', 'no_show'].includes(j.status));
  const fresh = open.filter(j => j.status === 'assigned' && !seen.has(j.id));
  open.forEach(j => seen.add(j.id));
  $('banner').innerHTML = !silent && fresh.length ? `<div class="banner" role="alert">Yeni iş: ${fresh[0].pt} alış · ${esc(fresh[0].from)} → ${esc(fresh[0].to)}</div>` : '';
  $('list').innerHTML = (open.length ? open.map(card).join('') : '<div class="empty">Şu an sana atanmış iş yok. Yeni iş atanınca burada görünecek.</div>') +
    (done.length ? `<h3 class="mute fw-normal">Tamamlanan (${done.length})</h3>` + done.map(j => `<div class="jc"><strong>${j.code}</strong><div class="mute">${j.pt} · ${esc(j.from)} → ${esc(j.to)}</div></div>`).join('') : '');
  $('list').querySelectorAll('[data-a]').forEach(b => b.onclick = async () => {
    const j = S.jobs.find(x => x.id === +b.dataset.id), a = b.dataset.a;
    if (a === 'reject' && !confirm('İşi reddetmek istiyor musun?')) return;
    try {
      await updateJobStatus(j.id, a === 'reject' ? 'rejected' : a === 'accept' ? 'accepted' : a);
      toast(a === 'reject' ? 'İş reddedildi' : 'Durum güncellendi');
      await render(true);
    } catch (error) { toast(error.message); }
  });
}
render(true);
setInterval(() => render(true), 30000);
