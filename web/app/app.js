requireRole('ops');
let S = { jobs: [], drivers: [], vehicles: [] }, filter = 'all', q = '', openId = null, jobsDate = tenantToday();
let companyUsers = [];
const $ = id => document.getElementById(id);
$('co').textContent = SESSION.tenantName; $('logout').onclick = logout;
const ini = n => String(n || '?').split(' ').map(x => x[0]).slice(0, 2).join('').toUpperCase();
$('side-user-name').textContent = SESSION.user; $('side-user-role').textContent = SESSION.role === 'company_admin' ? 'Firma yöneticisi' : 'Operasyon';
$('user-avatar').textContent = ini(SESSION.user || SESSION.tenantName || 'A');
document.querySelectorAll('.crm-nav [data-v="finance"], .crm-nav [data-v="places"], .crm-nav [data-v="reports"], .crm-nav [data-v="users"], .crm-nav [data-v="integrations"], .admin-nav').forEach(link => link.hidden = SESSION.role !== 'company_admin');
const dName = id => (S.drivers.find(d => d.id === id) || {}).name || null;
const vOf = id => { const d = S.drivers.find(x => x.id === id); return d && S.vehicles.find(v => v.id === d.vehicle); };
const view = () => (location.hash || '#home').slice(1);
if (SESSION.role !== 'company_admin') document.querySelectorAll('.crm-nav [data-v="finance"], .crm-nav [data-v="places"], .crm-nav [data-v="reports"], .crm-nav [data-v="users"], .crm-nav [data-v="integrations"], .admin-nav').forEach(link => link.remove());
const mobilePreview = $('mobile-demo-toggle'), previewNotice = $('mobile-preview-notice');
function setMobilePreview(enabled) {
  document.body.classList.toggle('mobile-preview', enabled);
  previewNotice.hidden = !enabled;
  if (enabled && view().startsWith('crm/')) location.hash = '#home';
  mobilePreview.textContent = enabled ? 'CRM’ye dön' : 'Mobil demo';
  mobilePreview.setAttribute('aria-pressed', String(enabled));
  $('sidebar-mobile-demo').hidden = enabled;
}
mobilePreview.onclick = () => setMobilePreview(!document.body.classList.contains('mobile-preview'));
$('mobile-preview-return').onclick = () => setMobilePreview(false);
$('mobile-preview-dismiss').onclick = () => { previewNotice.hidden = true; };
$('sidebar-mobile-demo').onclick = () => setMobilePreview(true);

const FILTERS = [['all', 'Tümü'], ['waiting', 'Şoför bekliyor'], ['active', 'Devam eden'], ['done', 'Tamamlanan']];
const inFilter = j => filter === 'all' || (filter === 'waiting' && ['created', 'rejected'].includes(j.status)) ||
  (filter === 'active' && ['assigned', 'accepted', 'on_the_way', 'arrived', 'picked_up'].includes(j.status)) ||
  (filter === 'done' && ['completed', 'cancelled', 'no_show'].includes(j.status));

function render() {
  document.querySelectorAll('[data-v]').forEach(a => a.classList.toggle('on', a.dataset.v === view()));
  const v = view(), m = $('view');
  if (Workspace.render(v)) return;
  if (CRM.render(v)) return;
  if (v === 'home') return dashboardPage();
  if (v === 'places') return savedPlacesPage();
  if (v === 'uetds') return uetdsPage();
  if (v === 'drivers' || v === 'vehicles') return crudPage(v);
  if (v === 'finance' && SESSION.role === 'company_admin') return financePage();
  if (v === 'reports' && SESSION.role === 'company_admin') return reportPage();
  if (v === 'users' && SESSION.role === 'company_admin') return usersPage();
  if (v === 'integrations' && SESSION.role === 'company_admin') return integrationsPage();
  if (['finance', 'reports', 'users', 'integrations', 'vehicle-expenses'].includes(v)) { location.hash = v === 'vehicle-expenses' ? '#finance' : '#jobs'; return; }
  const jobs = S.jobs.filter(j => inFilter(j) && (`${j.code} ${j.name} ${j.from} ${j.to}`).toLowerCase().includes(q.toLowerCase()))
    .sort((a, b) => a.pt.localeCompare(b.pt));
  const cnt = f => S.jobs.filter(j => f(j)).length;
  const shownDate = new Date(`${jobsDate}T12:00:00`);
  m.innerHTML = `<div class="bar"><div><h1>Transferler</h1><div class="job-date-tools"><button class="btn ghost sm" id="jobs-prev" aria-label="Önceki gün">‹</button><label class="mute">Tarih<input id="jobs-date" type="date" value="${esc(jobsDate)}"></label><button class="btn ghost sm" id="jobs-next" aria-label="Sonraki gün">›</button><button class="btn ghost sm" id="jobs-today">Bugün</button><span class="mute">${shownDate.toLocaleDateString('tr-TR', { weekday: 'long', day: 'numeric', month: 'long' })}</span></div></div><button class="btn" id="add">Yeni iş ekle</button></div>
  <div class="stats mb-16">
    <div class="stat"><b>${S.jobs.length}</b><span class="mute">toplam</span></div>
    <div class="stat"><b>${cnt(j => ['on_the_way', 'arrived', 'picked_up'].includes(j.status))}</b><span class="mute">devam ediyor</span></div>
    <div class="stat"><b>${cnt(j => ['created', 'rejected'].includes(j.status))}</b><span class="mute">şoför bekliyor</span></div>
    <div class="stat"><b>${cnt(j => j.status === 'completed')}</b><span class="mute">tamamlandı</span></div></div>
  <div class="tools"><input id="q" type="search" placeholder="İş kodu, müşteri veya adres ara" value="${esc(q)}" aria-label="Ara">
    ${FILTERS.map(([k, l]) => `<button class="chip" data-f="${k}" aria-pressed="${filter === k}">${l}</button>`).join('')}</div>
  <div class="tw"><table class="jt"><thead><tr><th>Alış</th><th>Güzergah</th><th>Müşteri</th><th>Şoför</th><th>Durum</th></tr></thead><tbody>
  ${jobs.map(j => `<tr data-id="${j.id}"><td><div class="t">${j.pt}</div><div class="mute">en geç ${j.dl}</div>${j.seriesId ? `<small class="mute">${j.seriesLeg === 'return' ? 'Dönüş' : j.seriesLeg === 'outbound' ? 'Gidiş' : 'Tekrarlı'}${j.seriesFrequency === 'daily' ? ' · Her gün' : j.seriesFrequency === 'weekly' ? ' · Her hafta' : ''}${j.seriesOccurrence ? ` · ${j.seriesOccurrence}. tekrar` : ''}</small>` : ''}</td>
    <td><div class="rt"><span title="${esc(j.from)}">${esc(j.from)}</span><span title="${esc(j.to)}">${esc(j.to)}</span></div></td><td>${esc(j.name)}<div class="mute">${j.pax} kişi</div></td>
    <td>${dName(j.driver) ? `<span class="av">${ini(dName(j.driver))}</span>${esc(dName(j.driver))}` : '<span class="mute">Atanmadı</span>'}</td><td>${badge(j.status)} ${j.needsDriverCheck ? '<small class="departure-flag">Kontrol gerekli</small>' : ''}</td></tr>`).join('')}
  </tbody></table>${jobs.length ? '' : '<div class="empty">Bu filtreye uyan iş yok. Yeni iş ekleyerek başlayın.</div>'}</div>`;
  $('add') && ($('add').onclick = openNew);
  $('jobs-prev').onclick = () => { jobsDate = shiftDate(jobsDate, -1); refresh(); };
  $('jobs-next').onclick = () => { jobsDate = shiftDate(jobsDate, 1); refresh(); };
  $('jobs-today').onclick = () => { jobsDate = tenantToday(); refresh(); };
  $('jobs-date').onchange = event => { if (event.target.value) { jobsDate = event.target.value; refresh(); } };
  $('q').oninput = e => { q = e.target.value; const p = e.target.selectionStart; render(); $('q').focus(); $('q').setSelectionRange(p, p); };
  m.querySelectorAll('.chip').forEach(c => c.onclick = () => { filter = c.dataset.f; render(); });
  m.querySelectorAll('tbody tr').forEach(r => r.onclick = () => openJob(+r.dataset.id));
}

function uetdsPage() {
  const jobs = S.jobs.slice().sort((a, b) => a.pt.localeCompare(b.pt));
  const needsReport = jobs.filter(job => !job.uetds_status || ['not_reported', 'pending', 'failed'].includes(job.uetds_status));
  const labels = { not_reported: 'Bildirilmedi', pending: 'Bekliyor', reported: 'Bildirildi', failed: 'Hata', not_required: 'Gerekli değil' };
  $('view').innerHTML = `<div class="bar"><div><h1>U-ETDS takip</h1><div class="mute">${esc(jobsDate)} tarihli transferlerin yerel bildirim takibi. Bu ekran otomatik U-ETDS gönderimi yapmaz.</div></div><label>Tarih<input id="uetds-date" type="date" value="${esc(jobsDate)}"></label></div><div class="stats mb-16"><div class="stat"><b>${jobs.length}</b><span class="mute">günün transferi</span></div><div class="stat"><b>${needsReport.length}</b><span class="mute">takip gereken</span></div><div class="stat"><b>${jobs.filter(job => job.uetds_status === 'reported').length}</b><span class="mute">bildirildi</span></div></div><div class="tw"><table class="ct"><thead><tr><th>Saat / kod</th><th>Yolcu</th><th>Güzergah</th><th>U-ETDS durumu</th><th>Referans</th><th></th></tr></thead><tbody>${jobs.map(job => `<tr><td><b>${esc(job.pt)}</b><div class="mute">${esc(job.code)}</div></td><td>${esc(job.name)}<div class="mute">${job.pax} yolcu</div></td><td>${esc(job.from)} → ${esc(job.to)}</td><td><span class="pill ${job.uetds_status === 'reported' ? 's-go' : job.uetds_status === 'failed' ? 's-new' : 's-as'}">${esc(labels[job.uetds_status] || 'Bildirilmedi')}</span></td><td>${esc(job.uetds_reference || '—')}</td><td><button class="btn ghost sm" data-uetds-job="${job.id}">Kaydı aç</button></td></tr>`).join('')}</tbody></table>${jobs.length ? '' : '<div class="empty">Bu tarihte transfer bulunmuyor.</div>'}</div>`;
  $('uetds-date').onchange = event => { if (event.target.value) { jobsDate = event.target.value; refresh(); } };
  $('view').querySelectorAll('[data-uetds-job]').forEach(button => button.onclick = () => openJob(Number(button.dataset.uetdsJob)));
}

function dashboardPage() {
  const today = tenantToday();
  const jobs = S.jobs.slice().sort((a, b) => a.pt.localeCompare(b.pt));
  const waiting = jobs.filter(job => ['created', 'rejected'].includes(job.status));
  const active = jobs.filter(job => ['assigned', 'accepted', 'on_the_way', 'arrived', 'picked_up'].includes(job.status));
  const done = jobs.filter(job => ['completed', 'cancelled', 'no_show'].includes(job.status));
  const locationMissing = S.drivers.filter(driver => driver.isActive && (!driver.lastLat || !driver.lastLng));
  const alertCount = waiting.length + jobs.filter(job => job.departureOverdue || job.needsDriverCheck).length + locationMissing.length;
  const upcoming = jobs.filter(job => !['completed', 'cancelled', 'no_show'].includes(job.status)).slice(0, 6);
  const attentionDrivers = locationMissing.slice(0, 5);
  $('view').innerHTML = `<section class="crm-dashboard">
    <div class="crm-page-head"><div><div class="crm-eyebrow">OPERASYON MERKEZİ</div><h1>Günaydın, ${esc(SESSION.user)} <span class="crm-wave">👋</span></h1><p>${new Intl.DateTimeFormat('tr-TR', { timeZone: SESSION.timezone, weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' }).format(new Date())} <span>·</span> Günlük operasyon görünümü</p></div><div class="crm-page-actions"><span class="crm-live"><i></i> Canlı veri</span><button class="btn ghost" id="crm-refresh">↻ Yenile</button><button class="btn" id="crm-add-job">+ Transfer oluştur</button></div></div>
    <section class="crm-overview"><div class="crm-overview-copy"><span class="crm-eyebrow">BUGÜNÜN PLANI</span><h2>Operasyon özeti</h2><p>Bugünkü transferleri, atamaları ve saha hareketlerini buradan yönetin.</p><div class="crm-overview-metrics"><div><strong>${jobs.length}</strong><span>Planlanan transfer</span></div><div><strong>${active.length}</strong><span>Devam eden</span></div><div><strong>${done.length}</strong><span>Tamamlanan</span></div></div></div><div class="crm-overview-art" aria-hidden="true"><div class="crm-orbit orbit-one"></div><div class="crm-orbit orbit-two"></div><div class="crm-art-pin">↗</div><div class="crm-art-route"><i></i><span></span><i></i></div><small>${esc(SESSION.tenantName)}</small></div></section>
    <section class="crm-section"><div class="crm-section-head"><div><h2>Takip gerektirenler</h2><p>${alertCount ? `${alertCount} kayıt için ekip takibi gerekebilir.` : 'Şu anda öncelikli bir uyarı bulunmuyor.'}</p></div><a href="#jobs">İş listesine git <span>→</span></a></div><div class="crm-alert-grid"><a class="crm-alert red" href="#jobs"><span>ŞOFÖR BEKLİYOR</span><strong>${waiting.length}</strong><small>Atama yapılmamış transfer</small><i>İşleri görüntüle →</i></a><a class="crm-alert amber" href="#jobs"><span>GECİKEN / KONTROL</span><strong>${jobs.filter(job => job.departureOverdue || job.needsDriverCheck).length}</strong><small>Kalkış veya şoför durumu kontrolü</small><i>Kontrol listesine git →</i></a><a class="crm-alert neutral" href="#drivers"><span>KONUM BİLGİSİ YOK</span><strong>${locationMissing.length}</strong><small>Konum paylaşmamış aktif şoför</small><i>Şoförleri görüntüle →</i></a></div></section>
    <div class="crm-content-grid"><section class="crm-panel"><div class="crm-panel-head"><div><h2>Sıradaki transferler</h2><p>Gün içindeki planlanmış hareketler</p></div><a href="#jobs">Tüm transferler <span>→</span></a></div>${upcoming.length ? `<div class="crm-record-list">${upcoming.map(job => `<button class="crm-record" data-job-id="${job.id}"><span class="crm-record-time">${esc(job.pt)}</span><span class="crm-record-main"><b>${esc(job.code)} · ${esc(job.name)}</b><small>${esc(job.from)} → ${esc(job.to)}</small></span><span class="crm-record-status">${badge(job.status)}</span></button>`).join('')}</div>` : '<div class="crm-empty">Bugün için planlanmış transfer yok.</div>'}</section>
    <section class="crm-panel"><div class="crm-panel-head"><div><h2>Saha ekibi</h2><p>Şoför ve araç durumu</p></div><a href="#drivers">Ekibi görüntüle <span>→</span></a></div><div class="crm-fleet-summary"><div><span>Aktif şoför</span><b>${S.drivers.filter(driver => driver.isActive).length}</b></div><div><span>Aktif araç</span><b>${S.vehicles.filter(vehicle => vehicle.isActive).length}</b></div></div>${attentionDrivers.length ? `<div class="crm-driver-list">${attentionDrivers.slice(0,3).map(driver => `<div class="crm-driver"><span class="side-avatar">${esc(ini(driver.name || '?'))}</span><span><b>${esc(driver.name)}</b><small>Henüz konum paylaşılmadı</small></span><i>Kontrol</i></div>`).join('')}</div>` : `<div class="crm-empty crm-good">Eksik konum bildirimi yok.</div>`}</section></div>
    <section class="crm-demo-banner"><div><span class="crm-eyebrow">MOBİL DEMO</span><h2>Şoför uygulaması görünümünü inceleyin</h2><p>Masaüstü CRM’den ayrılmadan mobil deneyimi ayrı bir önizlemede açın.</p></div><button class="btn" id="crm-mobile-demo">Mobil demoyu aç <span>↗</span></button></section>
  </section>`;
  $('crm-refresh').onclick = refresh; $('crm-add-job').onclick = openNew; $('crm-mobile-demo').onclick = () => setMobilePreview(true);
$('view').querySelectorAll('[data-job-id]').forEach(button => button.onclick = () => openJob(Number(button.dataset.jobId)));
}
let placeRequestId = 0, editingPlaceId = null;
function savedPlacesPage() {
  const requestId = ++placeRequestId;
  $('view').innerHTML = `<div class="bar"><div><h1>Firmaya özel kayıtlı adresler</h1><div class="mute">Bu adresler yalnızca ${esc(SESSION.tenantName)} firmasında kullanılır.</div></div><button class="btn" id="place-add">Adres ekle</button></div><div id="saved-place-list" class="empty">Adresler yükleniyor…</div>`;
  $('place-add').onclick = () => openPlaceForm();
  api('/places').then(result => {
    if (requestId !== placeRequestId || view() !== 'places') return;
    const rows = result.data || [];
    $('saved-place-list').className = rows.length ? 'saved-place-list' : 'empty';
    $('saved-place-list').innerHTML = rows.map(place => `<article class="saved-place"><div><b>${esc(place.name)}</b><div class="mute">${esc(place.address)}</div><small>${Number(place.lat).toFixed(5)}, ${Number(place.lng).toFixed(5)}</small></div><div class="saved-place-actions"><button class="btn ghost sm" data-place-edit="${place.id}">Düzenle</button><button class="btn ghost sm" data-place-delete="${place.id}">Sil</button></div></article>`).join('') || 'Henüz kayıtlı adres yok. Yeni adres ekleyerek transfer formlarında kullanabilirsiniz.';
    $('saved-place-list').querySelectorAll('[data-place-edit]').forEach(button => button.onclick = () => openPlaceForm(rows.find(place => place.id === Number(button.dataset.placeEdit))));
    $('saved-place-list').querySelectorAll('[data-place-delete]').forEach(button => button.onclick = async () => {
      const place = rows.find(item => item.id === Number(button.dataset.placeDelete));
      if (!place || !confirm(`${place.name} adresi silinsin mi?`)) return;
      try { await deletePlace(place.id); toast('Kayıtlı adres silindi'); savedPlacesPage(); }
      catch (error) { toast(error.message); }
    });
  }).catch(error => {
    if (requestId === placeRequestId && view() === 'places') $('saved-place-list').innerHTML = `<span class="warn">${esc(error.message)}</span>`;
  });
}
function openPlaceForm(place = null) {
  editingPlaceId = place?.id ?? null;
  const form = $('place-form'), address = form.elements.address;
  form.reset();
  $('place-dialog-title').textContent = place ? 'Kayıtlı adresi düzenle' : 'Kayıtlı adres ekle';
  form.elements.name.value = place?.name || '';
  address.value = place?.address || '';
  if (place) { address.dataset.lat = place.lat; address.dataset.lon = place.lng; address.classList.add('ok'); }
  else { delete address.dataset.lat; delete address.dataset.lon; address.classList.remove('ok'); }
  $('place-error').hidden = true;
  $('place-dialog').showModal();
}
$('place-cancel').onclick = () => $('place-dialog').close();
$('place-form').addEventListener('submit', async event => {
  event.preventDefault();
  const form = event.currentTarget, address = form.elements.address, error = $('place-error');
  if (!address.dataset.lat || !address.dataset.lon) { error.textContent = 'Adres önerilerinden bir adres seçin; koordinat gerekli.'; error.hidden = false; return; }
  const button = form.querySelector('[type="submit"]'); button.disabled = true; error.hidden = true;
  try {
    await savePlace(editingPlaceId, { name: form.elements.name.value.trim(), address: address.value.trim(), lat: Number(address.dataset.lat), lng: Number(address.dataset.lon) });
    $('place-dialog').close(); toast('Kayıtlı adres kaydedildi'); savedPlacesPage();
  } catch (e) { error.textContent = e.message; error.hidden = false; }
  finally { button.disabled = false; }
});
let reportRequestId = 0;
async function financeAllPages(date) {
  const first = await api(`/finance/jobs?date=${encodeURIComponent(date)}&per_page=100&page=1`);
  const data = first.data || {};
  let jobs = data.jobs || [];
  for (let page = 2; page <= (data.jobs_meta?.last_page || 1); page++) {
    const next = await api(`/finance/jobs?date=${encodeURIComponent(date)}&per_page=100&page=${page}`);
    jobs = jobs.concat(next.data?.jobs || []);
  }
  data.jobs = jobs;
  return { data };
}
function reportPage() {
  const date = $('view').dataset.reportDate || tenantToday(); $('view').dataset.reportDate = date;
  const period = $('view').dataset.reportPeriod || 'daily'; $('view').dataset.reportPeriod = period;
  const periodLabel = { daily: 'Günlük rapor', weekly: 'Haftalık rapor', monthly: 'Aylık rapor', yearly: 'Yıllık rapor' }[period];
  $('view').innerHTML = `<div class="bar"><div><h1>${periodLabel}</h1><div class="mute">Transfer hacmi ve tamamlanma özeti</div></div></div>
    <div class="report-date"><label>Dönem<select id="report-period"><option value="daily" ${period === 'daily' ? 'selected' : ''}>Günlük</option><option value="weekly" ${period === 'weekly' ? 'selected' : ''}>Haftalık</option><option value="monthly" ${period === 'monthly' ? 'selected' : ''}>Aylık</option><option value="yearly" ${period === 'yearly' ? 'selected' : ''}>Yıllık</option></select></label><button class="btn ghost" id="report-prev" aria-label="Önceki dönem">‹</button><label>Tarih<input id="report-date" type="date" value="${esc(date)}"></label><button class="btn ghost" id="report-next" aria-label="Sonraki dönem">›</button><button class="btn ghost" id="report-today">Bugün</button><button class="btn ghost" id="report-csv">CSV indir</button></div>
    <div id="report-content" aria-live="polite"><div class="empty">Rapor yükleniyor…</div></div>`;
  const changeDate = next => { $('view').dataset.reportDate = next; reportPage(); };
  const shift = direction => { const d = new Date(`${date}T12:00:00`); if (period === 'daily') d.setDate(d.getDate() + direction); else if (period === 'weekly') d.setDate(d.getDate() + 7 * direction); else if (period === 'monthly') d.setMonth(d.getMonth() + direction); else d.setFullYear(d.getFullYear() + direction); return d.toLocaleDateString('en-CA'); };
  $('report-prev').onclick = () => changeDate(shift(-1)); $('report-next').onclick = () => changeDate(shift(1));
  $('report-today').onclick = () => changeDate(tenantToday()); $('report-date').onchange = e => { if (e.target.value) changeDate(e.target.value); };
  $('report-period').onchange = e => { $('view').dataset.reportPeriod = e.target.value; reportPage(); };
  $('report-csv').onclick = async () => {
    try {
      const endpoint = `/reports/period?period=${period}&date=${encodeURIComponent(date)}&format=csv`;
      const response = await fetch(API_BASE + endpoint, { headers: { Authorization: `Bearer ${SESSION.token}` } });
      if (!response.ok) throw new Error('CSV raporu indirilemedi.');
      const blob = await response.blob(), url = URL.createObjectURL(blob), link = document.createElement('a'); link.href = url; link.download = `transfer-raporu-${period}-${date}.csv`; link.click(); URL.revokeObjectURL(url);
    } catch (error) { toast(error.message); }
  };
  const requestId = ++reportRequestId;
  const reportUrl = period === 'daily' ? `/reports/daily?date=${encodeURIComponent(date)}` : `/reports/period?period=${period}&date=${encodeURIComponent(date)}`;
  api(reportUrl).then(result => {
    if (requestId !== reportRequestId || view() !== 'reports') return;
    const data = result.data;
    $('report-content').innerHTML = `<div class="stats report-stats">
      <div class="stat"><b>${Number(data.total_jobs) || 0}</b><span class="mute">toplam transfer</span></div>
      <div class="stat"><b>${Number(data.active_jobs) || 0}</b><span class="mute">aktif işler</span></div>
      <div class="stat"><b>${Number(data.waiting_jobs) || 0}</b><span class="mute">şoför bekliyor</span></div>
      <div class="stat"><b>${Number(data.completed_jobs) || 0}</b><span class="mute">tamamlandı</span></div>
      <div class="stat"><b>${Number(data.cancelled_jobs) || 0}</b><span class="mute">iptal</span></div>
      <div class="stat"><b>${Number(data.no_show_jobs) || 0}</b><span class="mute">yolcu gelmedi</span></div>
    </div><section class="report-revenue"><div><div class="mute">Tamamlanan transfer geliri</div><strong>${money(data.revenue_completed)}</strong></div><div class="mute">${Number(data.priced_completed_jobs) || 0} fiyat kaydı</div></section>
    <section class="report-status"><h2>Durum dağılımı</h2><div class="report-status-list">${Object.entries(data.status_counts || {}).map(([key, count]) => `<div><span>${esc((STATUS[key] || [key])[0])}</span><b>${Number(count)}</b></div>`).join('') || '<div class="mute">Bu tarihte transfer yok.</div>'}</div></section>
    ${period === 'daily' ? `<section class="report-status"><h2>Raporu e-postayla gönder</h2><p class="mute">Seçili günün transfer ve tahsilat dökümü CSV eki olarak gönderilir.</p><form id="report-email-form" class="report-email-form"><label>Alıcı e-posta adresi<input name="email" type="email" required maxlength="254" placeholder="muhasebe@firma.com"></label><button class="btn" type="submit">Raporu gönder</button><div class="warn" id="report-email-result" hidden></div></form></section>` : ''}`;
    $('report-email-form')?.addEventListener('submit', async event => {
      event.preventDefault(); const form = event.currentTarget, button = form.querySelector('[type="submit"]'), resultBox = $('report-email-result');
      button.disabled = true; resultBox.hidden = true;
      try { const sent = await api('/reports/daily/email', { method: 'POST', body: { date, email: form.elements.email.value.trim() } }); resultBox.textContent = sent.message; resultBox.classList.remove('error'); resultBox.classList.add('success'); resultBox.hidden = false; }
      catch (error) { resultBox.textContent = error.message; resultBox.classList.remove('success'); resultBox.classList.add('error'); resultBox.hidden = false; }
      finally { button.disabled = false; }
    });
  }).catch(error => { if (requestId === reportRequestId && view() === 'reports') $('report-content').innerHTML = `<div class="empty warn">${esc(error.message)}</div>`; });
}

let financeRequestId = 0;
function shiftDate(value, amount) {
  const [year, month, day] = value.split('-').map(Number);
  const date = new Date(Date.UTC(year, month - 1, day + amount));
  return `${date.getUTCFullYear()}-${String(date.getUTCMonth() + 1).padStart(2, '0')}-${String(date.getUTCDate()).padStart(2, '0')}`;
}
const money = value => new Intl.NumberFormat('tr-TR', { style: 'currency', currency: 'TRY' }).format(Number(value) || 0);
function financePage() {
  const section = $('view').dataset.financeSection || 'jobs';
  if (section === 'vehicle-expenses') return vehicleExpensesPage();
  const date = $('view').dataset.financeDate || tenantToday();
  $('view').dataset.financeDate = date;
  $('view').innerHTML = `<div class="bar"><div><h1>Finans</h1><div class="mute">Transfer geliri, tahsilat ve gider özeti</div></div></div>${financeTabs('jobs')}
    <div class="report-date"><button class="btn ghost" id="finance-prev" aria-label="Önceki gün">‹</button><label>Tarih<input id="finance-date" type="date" value="${esc(date)}"></label><button class="btn ghost" id="finance-next" aria-label="Sonraki gün">›</button><button class="btn ghost" id="finance-today">Bugün</button></div>
    <div id="finance-content" aria-live="polite"><div class="empty">Mali kayıtlar yükleniyor…</div></div>`;
  bindFinanceTabs();
  const changeDate = next => { $('view').dataset.financeDate = next; financePage(); };
  $('finance-prev').onclick = () => changeDate(shiftDate(date, -1));
  $('finance-next').onclick = () => changeDate(shiftDate(date, 1));
  $('finance-today').onclick = () => changeDate(tenantToday());
  $('finance-date').onchange = e => { if (e.target.value) changeDate(e.target.value); };
  const requestId = ++financeRequestId;
  financeAllPages(date).then(result => {
    if (requestId !== financeRequestId || view() !== 'finance' || $('view').dataset.financeSection === 'vehicle-expenses') return;
    const summary = result.data, jobs = summary.jobs || [];
    const fuelCost = Number(summary.fuel_cost) || 0, otherCost = Number(summary.other_expenses) || 0;
    const vehicleExpenseTotal = Number(summary.vehicle_expenses_total) || 0;
    const profit = (Number(summary.revenue) || 0) - fuelCost - otherCost - vehicleExpenseTotal;
    $('finance-content').innerHTML = `<div class="stats report-stats">
      <div class="stat"><b>${jobs.length}</b><span class="mute">transfer</span></div>
      <div class="stat"><b>${money(summary.revenue)}</b><span class="mute">girilen gelir</span></div>
      <div class="stat"><b>${money(summary.received)}</b><span class="mute">tahsil edilen</span></div>
      <div class="stat"><b>${money(summary.outstanding)}</b><span class="mute">bekleyen tahsilat</span></div>
      <div class="stat"><b>${money(fuelCost + otherCost)}</b><span class="mute">toplam gider</span></div>
      <div class="stat"><b>${money(vehicleExpenseTotal)}</b><span class="mute">araç giderleri</span></div>
      <div class="stat"><b>${money(profit)}</b><span class="mute">net fark</span></div>
      <div class="stat"><b>${Number(summary.distance_km || 0).toLocaleString('tr-TR')} km</b><span class="mute">rota mesafesi</span></div>
      <div class="stat"><b>${Number(summary.fuel_liters || 0).toLocaleString('tr-TR')} L</b><span class="mute">yakıt</span></div>
    </div>
    <section class="report-status"><h2>Transfer bazında maliyet</h2><div class="finance-list">${jobs.map(j => {
      const fuel = Number(j.fuel_liters || 0) * Number(j.fuel_unit_price || 0), other = Number(j.other_expenses || 0);
      const paymentStatus = !j.price ? 'Gelir girilmemiş' : Number(j.paid_amount || 0) >= Number(j.price) ? 'Ödendi' : Number(j.paid_amount || 0) > 0 ? 'Kısmi ödendi' : 'Ödenmedi';
      return `<article class="finance-job"><div class="finance-job-head"><div><b>${esc(j.code)}</b><div class="mute">${esc(j.customer_name)}</div></div><span>${esc((STATUS[j.status] || [j.status])[0])} · ${paymentStatus}</span></div><div class="finance-data-grid"><div><small>Gelir</small><b>${money(j.price)}</b></div><div><small>Tahsil edilen</small><b>${money(j.paid_amount)}</b></div><div><small>Mesafe</small><b>${j.route_distance_km == null ? '—' : `${Number(j.route_distance_km).toLocaleString('tr-TR')} km`}</b></div><div><small>Yakıt</small><b>${j.fuel_liters == null ? '—' : `${Number(j.fuel_liters).toLocaleString('tr-TR')} L`}</b><span class="mute">${money(fuel)}</span></div><div><small>Toplam gider</small><b>${money(fuel + other)}</b></div></div><button class="btn ghost sm" data-finance-edit="${j.id}">Detayları gir / düzenle</button></article>`;
    }).join('') || '<div class="empty">Seçilen tarihte transfer bulunmuyor.</div>'}</div></section>`;
    $('finance-content').querySelectorAll('[data-finance-edit]').forEach(button => button.onclick = () => openFinanceEdit(jobs.find(j => j.id === Number(button.dataset.financeEdit))));
  }).catch(error => {
    if (requestId !== financeRequestId || view() !== 'finance' || $('view').dataset.financeSection === 'vehicle-expenses') return;
    $('finance-content').innerHTML = `<div class="empty warn" role="alert">${esc(error.message || 'Finans kayıtları yüklenemedi.')}</div>`;
  });
}

function financeTabs(active) {
  return `<div class="finance-tabs" role="tablist" aria-label="Finans bölümleri">
    <button type="button" role="tab" aria-selected="${active === 'jobs'}" class="${active === 'jobs' ? 'active' : ''}" data-finance-section="jobs">Transfer finansı</button>
    <button type="button" role="tab" aria-selected="${active === 'vehicle-expenses'}" class="${active === 'vehicle-expenses' ? 'active' : ''}" data-finance-section="vehicle-expenses">Araç giderleri</button>
  </div>`;
}
function bindFinanceTabs() {
  document.querySelectorAll('[data-finance-section]').forEach(button => button.onclick = () => {
    $('view').dataset.financeSection = button.dataset.financeSection;
    financePage();
  });
}

let editingFinanceJob = null;
function updateFinancePreview() {
  const form = $('fnf');
  const revenue = Number(form.elements.price.value) || 0;
  const fuel = (Number(form.elements.fuel.value) || 0) * (Number(form.elements.fuelPrice.value) || 0);
  const other = Number(form.elements.other.value) || 0;
  $('fnsummary').textContent = `Yakıt gideri: ${money(fuel)} · Toplam gider: ${money(fuel + other)} · Net fark: ${money(revenue - fuel - other)}`;
}
function openFinanceEdit(job) {
  if (!job) return;
  editingFinanceJob = job.id;
  const form = $('fnf');
  form.elements.price.value = job.price ?? '';
  form.elements.distance.value = job.route_distance_km ?? '';
  form.elements.fuel.value = job.fuel_liters ?? '';
  form.elements.fuelPrice.value = job.fuel_unit_price ?? '';
  form.elements.other.value = job.other_expenses ?? 0;
  form.elements.note.value = job.expense_note ?? '';
  form.elements.paidAmount.value = job.paid_amount ?? 0;
  form.elements.paymentMethod.value = job.payment_method ?? '';
  form.elements.paymentNote.value = job.payment_note ?? '';
  $('fnt').textContent = `Mali detaylar · ${job.code}`;
  updateFinancePreview(); $('finance-history-list').textContent = 'Geçmiş yükleniyor…'; $('fndlg').showModal();
  api(`/finance/jobs/${job.id}/history`).then(result => {
    if (editingFinanceJob !== job.id) return;
    const events = result.data || [];
    if (!events.length) { $('finance-history-list').textContent = 'Henüz mali detay değişikliği yok.'; return; }
    const labels = { price: 'Gelir', route_distance_km: 'Mesafe', fuel_liters: 'Yakıt (L)', fuel_unit_price: 'Litre fiyatı', other_expenses: 'Diğer gider', expense_note: 'Not', paid_amount: 'Tahsil edilen', payment_method: 'Ödeme yöntemi', payment_note: 'Tahsilat notu' };
    $('finance-history-list').innerHTML = events.map(event => {
      const changes = typeof event.changes === 'string' ? JSON.parse(event.changes) : event.changes;
      const date = new Intl.DateTimeFormat('tr-TR', { timeZone: SESSION.timezone, dateStyle: 'short', timeStyle: 'short' }).format(new Date(event.created_at));
      const details = Object.entries(changes).map(([key, change]) => `${labels[key] || key}: ${change.from ?? '—'} → ${change.to ?? '—'}`).join(' · ');
      return `<div class="finance-history-event"><b>${esc(event.actor_name || 'Kullanıcı silinmiş')}</b><time>${esc(date)}</time><div>${esc(details)}</div></div>`;
    }).join('');
  }).catch(error => { if (editingFinanceJob === job.id) $('finance-history-list').textContent = error.message; });
}
const expenseTypeLabels = { fuel: 'Yakıt', maintenance: 'Bakım', insurance: 'Sigorta', toll: 'Otoyol / otopark', wash: 'Yıkama', repair: 'Onarım', other: 'Diğer' };
function vehicleExpensesPage() {
  $('view').innerHTML = `<div class="bar"><div><h1>Finans</h1><div class="mute">Fişler, kilometre sayacı ve araç başına yakıt tüketimi</div></div><button class="btn" id="add-vehicle-expense">Gider ekle</button></div>
    ${financeTabs('vehicle-expenses')}
    <section id="vehicle-metrics" class="vehicle-metrics"></section><div id="vehicle-expense-list" class="finance-list"><div class="empty">Kayıtlar yükleniyor…</div></div>`;
  bindFinanceTabs();
  $('vehicle-metrics').innerHTML = S.vehicles.map(vehicle => `<article class="vehicle-metric-card"><b>${esc(vehicle.plate)}</b><span>${vehicle.currentOdometer == null ? 'Km girilmemiş' : `${Number(vehicle.currentOdometer).toLocaleString('tr-TR')} km`}</span><small>${vehicle.averageFuelConsumption == null ? 'Tüketim için ikinci yakıt kaydı gerekli' : `${Number(vehicle.averageFuelConsumption).toLocaleString('tr-TR')} L/100 km · ${money(vehicle.averageFuelCostPerKm)}/km`}</small></article>`).join('') || '<div class="empty">Önce araç ekleyin.</div>';
  $('add-vehicle-expense').onclick = openVehicleExpenseForm;
  apiAllPages('/vehicle-expenses').then(result => {
    if (view() !== 'finance' || $('view').dataset.financeSection !== 'vehicle-expenses') return;
    const entries = result.data || [];
    $('vehicle-expense-list').innerHTML = entries.map(entry => {
      const time = new Intl.DateTimeFormat('tr-TR', { timeZone: SESSION.timezone, dateStyle: 'short', timeStyle: 'short' }).format(new Date(entry.occurred_at));
      const fuelDetails = entry.type === 'fuel' ? `<div class="mute">${Number(entry.liters).toLocaleString('tr-TR')} L · sayaç ${Number(entry.odometer_km).toLocaleString('tr-TR')} km${entry.consumption_l_per_100km == null ? '' : ` · ${Number(entry.consumption_l_per_100km).toLocaleString('tr-TR')} L/100 km`}</div>` : '';
      return `<article class="finance-job"><div class="finance-job-head"><div><b>${esc(entry.plate)} · ${esc(expenseTypeLabels[entry.type] || entry.type)} · ${esc(entry.category)}</b><div class="mute">${esc(time)} · ${esc(entry.created_by_name || 'Kullanıcı silinmiş')}</div></div><strong>${money(entry.amount)}</strong></div>${fuelDetails}${entry.description ? `<div>${esc(entry.description)}</div>` : ''}${entry.receipt_name ? `<button class="btn ghost sm" data-expense-receipt="${entry.id}">Fişi indir · ${esc(entry.receipt_name)}</button>` : '<span class="mute">Fiş eklenmemiş</span>'}<div class="row-actions"><button class="btn ghost sm" data-expense-edit="${entry.id}">Düzenle</button><button class="btn ghost sm" data-expense-delete="${entry.id}">Sil</button></div></article>`;
    }).join('') || '<div class="empty">Henüz araç gider kaydı yok. İlk kaydı ekleyebilirsiniz.</div>';
    $('vehicle-expense-list').querySelectorAll('[data-expense-receipt]').forEach(button => button.onclick = () => downloadVehicleReceipt(button.dataset.expenseReceipt));
    $('vehicle-expense-list').querySelectorAll('[data-expense-edit]').forEach(button => button.onclick = () => openVehicleExpenseForm(entries.find(entry => entry.id === Number(button.dataset.expenseEdit))));
    $('vehicle-expense-list').querySelectorAll('[data-expense-delete]').forEach(button => button.onclick = async () => {
      const id = Number(button.dataset.expenseDelete); if (!confirm('Bu araç gideri ve ekli fişi silinsin mi?')) return;
      try { await api(`/vehicle-expenses/${id}`, { method: 'DELETE' }); S = await load(); vehicleExpensesPage(); toast('Araç gideri silindi'); } catch (error) { toast(error.message); }
    });
  }).catch(error => { if (view() === 'finance' && $('view').dataset.financeSection === 'vehicle-expenses') $('vehicle-expense-list').innerHTML = `<div class="empty warn">${esc(error.message)}</div>`; });
}
let editingExpenseId = null;
function openVehicleExpenseForm(entry = null) {
  editingExpenseId = entry?.id || null;
  const form = $('vehicle-expense-form'); form.reset();
  form.elements.vehicle_id.innerHTML = S.vehicles.filter(vehicle => vehicle.isActive || vehicle.id === entry?.vehicle_id).map(vehicle => `<option value="${vehicle.id}">${esc(vehicle.plate)} · ${esc(vehicle.model)}${vehicle.isActive ? '' : ' (devre dışı)'}</option>`).join('');
  if (!S.vehicles.some(vehicle => vehicle.isActive)) return toast('Önce etkin bir araç ekleyin.');
  form.elements.type.value = entry?.type || 'fuel'; form.elements.category.value = entry?.category || 'Yakıt'; form.elements.date.value = entry ? dateInTenantZone(entry.occurred_at) : tenantToday();
  form.elements.time.value = entry ? new Intl.DateTimeFormat('en-GB', { timeZone: SESSION.timezone, hour: '2-digit', minute: '2-digit', hourCycle: 'h23' }).format(new Date(entry.occurred_at)) : new Intl.DateTimeFormat('en-GB', { timeZone: SESSION.timezone, hour: '2-digit', minute: '2-digit', hourCycle: 'h23' }).format(new Date());
  if (entry) { form.elements.vehicle_id.value = entry.vehicle_id; form.elements.description.value = entry.description || ''; form.elements.amount.value = entry.amount; form.elements.liters.value = entry.liters ?? ''; form.elements.odometer_km.value = entry.odometer_km ?? ''; }
  $('vehicle-expense-title').textContent = entry ? 'Araç giderini düzenle' : 'Araç gideri ekle';
  form.querySelector('[type="submit"]').textContent = entry ? 'Değişiklikleri kaydet' : 'Kaydı ekle';
  updateVehicleExpenseFields(); $('vehicle-expense-error').hidden = true; $('vehicle-expense-dialog').showModal();
}
function updateVehicleExpenseFields() {
  const isFuel = $('vehicle-expense-form').elements.type.value === 'fuel';
  $('fuel-expense-fields').hidden = !isFuel; $('fuel-expense-hint').hidden = !isFuel;
  $('vehicle-expense-form').elements.liters.required = isFuel; $('vehicle-expense-form').elements.odometer_km.required = isFuel;
}
$('vehicle-expense-form').elements.type.addEventListener('change', event => {
  $('vehicle-expense-form').elements.category.value = expenseTypeLabels[event.target.value] || 'Diğer'; updateVehicleExpenseFields();
});
$('vehicle-expense-cancel').onclick = () => $('vehicle-expense-dialog').close();
$('vehicle-expense-form').addEventListener('submit', async event => {
  event.preventDefault(); const form = event.currentTarget, button = form.querySelector('[type="submit"]'), error = $('vehicle-expense-error');
  const data = new FormData(form); data.set('occurred_at', localDateTimeToUtc(data.get('date'), data.get('time'))); data.delete('date'); data.delete('time');
  button.disabled = true; error.hidden = true;
  try { await apiFile(editingExpenseId ? `/vehicle-expenses/${editingExpenseId}` : '/vehicle-expenses', data, editingExpenseId ? 'PUT' : 'POST'); $('vehicle-expense-dialog').close(); S = await load(); vehicleExpensesPage(); toast(editingExpenseId ? 'Araç gideri güncellendi' : 'Araç gideri eklendi'); editingExpenseId = null; }
  catch (e) { error.textContent = e.message; error.hidden = false; }
  finally { button.disabled = false; }
});
async function downloadVehicleReceipt(id) {
  try {
    const response = await fetch(API_BASE + `/vehicle-expenses/${id}/receipt`, { headers: { Authorization: `Bearer ${SESSION.token}` } });
    if (!response.ok) throw new Error('Fiş indirilemedi.');
    const blob = await response.blob(), url = URL.createObjectURL(blob), link = document.createElement('a');
    link.href = url; link.download = 'arac-fisi'; link.click(); URL.revokeObjectURL(url);
  } catch (error) { toast(error.message); }
}

['price', 'fuel', 'fuelPrice', 'other'].forEach(name => $('fnf').elements[name].addEventListener('input', updateFinancePreview));
$('fncancel').onclick = () => $('fndlg').close();
$('fnf').addEventListener('submit', async event => {
  event.preventDefault(); const form = event.currentTarget, button = form.querySelector('[type="submit"]'); button.disabled = true;
  const values = Object.fromEntries(new FormData(form));
  const payload = {
    price: values.price === '' ? null : Number(values.price),
    route_distance_km: values.distance === '' ? null : Number(values.distance),
    fuel_liters: values.fuel === '' ? null : Number(values.fuel),
    fuel_unit_price: values.fuelPrice === '' ? null : Number(values.fuelPrice),
    other_expenses: Number(values.other) || 0,
    expense_note: values.note || null,
    paid_amount: Number(values.paidAmount) || 0,
    payment_method: values.paymentMethod || null,
    payment_note: values.paymentNote || null
  };
  try { await api(`/finance/jobs/${editingFinanceJob}`, { method: 'PUT', body: payload }); $('fndlg').close(); await financePage(); toast('Mali detaylar kaydedildi'); }
  catch (error) { toast(error.message); }
  finally { button.disabled = false; }
});
$('fnroute').onclick = async () => {
  if (!editingFinanceJob) return;
  const button = $('fnroute'); button.disabled = true; button.textContent = 'Rota hesaplanıyor…';
  try { const result = await api(`/finance/jobs/${editingFinanceJob}/route-estimate`, { method: 'POST', body: {} }); $('fnf').elements.distance.value = result.data.distance_km; updateFinancePreview(); }
  catch (error) { toast(error.message); }
  finally { button.disabled = false; button.textContent = "Google Maps'ten tahmini mesafeyi al"; }
};

const userRoleLabels = { company_admin: 'Firma yöneticisi', operator: 'Operasyon', greeter: 'Karşılama görevlisi', driver: 'Şoför' };
async function usersPage() {
  $('view').innerHTML = '<div class="bar"><div><h1>Kullanıcılar</h1><div class="mute">Firma hesabındaki etkin kullanıcı terminal kotası bu hesapları sayar.</div></div><button class="btn" id="add-user">Kullanıcı ekle</button></div><div id="company-users" class="tw"><div class="empty">Kullanıcılar yükleniyor…</div></div>';
  $('add-user').onclick = openUserCreate;
  try {
    const result = await apiAllPages('/company/users'); companyUsers = result.data || [];
    if (view() !== 'users') return;
    $('company-users').innerHTML = `<table class="ct"><thead><tr><th>Kullanıcı</th><th>Rol</th><th>Telefon</th><th>Durum</th><th></th></tr></thead><tbody>${companyUsers.map(user => `<tr><td><b>${esc(user.name)}</b><div class="mute">${esc(user.username)}@${esc(SESSION.tenant)}</div></td><td>${userRoleLabels[user.role] || esc(user.role)}</td><td>${esc(user.phone || '—')}</td><td>${user.is_active ? 'Etkin' : 'Devre dışı'}</td><td>${user.role === 'company_admin' ? '<span class="mute">Yönetici hesabı</span>' : `<button class="btn ghost sm" data-user-edit="${user.id}">Düzenle</button> <button class="btn ghost sm" data-user-toggle="${user.id}" data-active="${user.is_active ? '1' : '0'}">${user.is_active ? 'Devre dışı bırak' : 'Etkinleştir'}</button>`}</td></tr>`).join('')}</tbody></table>`;
    $('company-users').querySelectorAll('[data-user-edit]').forEach(button=>button.onclick=()=>openUserEdit(Number(button.dataset.userEdit)));
    $('company-users').querySelectorAll('[data-user-toggle]').forEach(button => button.onclick = () => toggleCompanyUser(Number(button.dataset.userToggle), button.dataset.active === '1'));
  } catch (error) { if (view() === 'users' && $('company-users')) $('company-users').innerHTML = `<div class="empty warn">${esc(error.message)}</div>`; }
}
let integrationTokens = [], oneTimeIntegrationToken = '', oneTimeIntegrationTokenExpiry = '';
async function integrationsPage() {
  $('view').innerHTML = `<div class="bar"><div><h1>Entegrasyonlar</h1><div class="mute">Dış sistemlerden transfer kabul etmek için firma API anahtarları.</div></div></div>
    <section class="report-status"><h2>Gelen işler API'si</h2><p>POST <code>/api/v1/integrations/jobs</code> · Bearer API anahtarı · <code>Idempotency-Key</code> başlığı</p>
    <p class="mute">JSON alanları: pickup_address/lat/lng, dropoff_address/lat/lng, pickup_at, deadline_at, customer_name; opsiyonel customer_phone, pax_count, luggage_count, flight_no, notes, price ve external_id.</p></section>
    <section class="report-status"><h2>API anahtarları</h2><form id="integration-token-form" class="report-email-form"><label>Anahtar adı<input name="label" maxlength="100" required placeholder="Rezervasyon sistemi"></label><button class="btn" type="submit">Anahtar oluştur</button></form><div id="integration-token-once">${oneTimeIntegrationToken ? `<div class="warn">Anahtar yalnızca şimdi gösterilir; güvenli bir yere kaydedin.<br>Son kullanma: ${esc(oneTimeIntegrationTokenExpiry ? new Date(oneTimeIntegrationTokenExpiry).toLocaleDateString('tr-TR') : '')}<br><code>${esc(oneTimeIntegrationToken)}</code></div>` : ''}</div><div id="integration-token-list" class="empty">Yükleniyor…</div></section>`;
  oneTimeIntegrationToken = ''; oneTimeIntegrationTokenExpiry = '';
  const list = $('integration-token-list');
  try {
    const result = await api('/company/integrations/tokens'); integrationTokens = result.data || [];
    if (view() !== 'integrations') return;
    list.className = integrationTokens.length ? 'tw' : 'empty';
    list.innerHTML = integrationTokens.length ? `<table class="ct"><thead><tr><th>Ad</th><th>Durum</th><th>Son kullanım</th><th>Son kullanma</th><th></th></tr></thead><tbody>${integrationTokens.map(token => `<tr><td>${esc(token.label)}</td><td>${token.is_active ? 'Etkin' : 'İptal edildi'}</td><td>${token.last_used_at ? esc(new Date(token.last_used_at).toLocaleString('tr-TR')) : 'Henüz kullanılmadı'}</td><td>${token.expires_at ? esc(new Date(token.expires_at).toLocaleDateString('tr-TR')) : '—'}</td><td>${token.is_active ? `<button class="btn ghost sm" data-revoke-token="${token.id}">İptal et</button>` : ''}</td></tr>`).join('')}</tbody></table>` : 'Henüz entegrasyon anahtarı yok.';
    list.querySelectorAll('[data-revoke-token]').forEach(button => button.onclick = async () => {
      if (!confirm('Bu API anahtarı hemen iptal edilsin mi?')) return;
      try { await api(`/company/integrations/tokens/${button.dataset.revokeToken}`, { method: 'DELETE' }); integrationsPage(); }
      catch (error) { toast(error.message); }
    });
  } catch (error) { list.className = 'empty warn'; list.textContent = error.message; }
  $('integration-token-form').addEventListener('submit', async event => {
    event.preventDefault(); const form = event.currentTarget, button = form.querySelector('[type=submit]'); button.disabled = true;
    try {
      const result = await api('/company/integrations/tokens', { method: 'POST', body: { label: form.elements.label.value.trim() } });
      oneTimeIntegrationToken = result.data.token; oneTimeIntegrationTokenExpiry = result.data.expires_at;
      form.reset(); await integrationsPage();
    } catch (error) { toast(error.message); }
    finally { button.disabled = false; }
  }, { once: true });
}
let editingUserId=null;
function configureUserForm(edit){const f=$('uf');f.elements.role.disabled=edit;f.elements.password.required=!edit;f.elements.password.placeholder=edit?'Değiştirmeyecekseniz boş bırakın':'';$('udlg').querySelector('h2').textContent=edit?'Kullanıcı bilgilerini düzenle':'Kullanıcı ekle';f.querySelector('[type="submit"]').textContent=edit?'Değişiklikleri kaydet':'Kullanıcıyı oluştur';}
function openUserEdit(id){const user=companyUsers.find(u=>u.id===id);if(!user)return;editingUserId=id;const f=$('uf');f.reset();configureUserForm(true);for(const k of ['username','name','phone','role'])f.elements[k].value=user[k]||'';$('user-vehicle-row').hidden=true;$('udlg').showModal();}
function openUserCreate() {
  editingUserId=null;configureUserForm(false);
  const form = $('uf'); form.reset(); form.elements.role.value = 'operator';
  const vehicles = S.vehicles.filter(vehicle => vehicle.isActive);
  form.elements.vehicle_id.innerHTML = '<option value="">Araç seçin</option>' + vehicles.map(vehicle => `<option value="${vehicle.id}">${esc(vehicle.plate)} · ${esc(vehicle.model)}</option>`).join('');
  $('user-vehicle-row').hidden = true; $('udlg').showModal();
}
$('uf').elements.role.addEventListener('change', () => { $('user-vehicle-row').hidden = $('uf').elements.role.value !== 'driver'; });
$('ucancel').onclick = () => $('udlg').close();
$('uf').addEventListener('submit', async event => {
  event.preventDefault(); const form = event.currentTarget, button = form.querySelector('[type="submit"]'); button.disabled = true;
  const values = Object.fromEntries(new FormData(form));
  const payload = { username: values.username.trim(), name: values.name.trim(), phone: values.phone.trim() || null, password: values.password, role: values.role, vehicle_id: values.role === 'driver' ? Number(values.vehicle_id) : null };
  const editId=editingUserId;if(editId){delete payload.role;delete payload.vehicle_id;if(!payload.password)delete payload.password;}
  try { await api(editId?'/company/users/'+editId:'/company/users', { method: editId?'PUT':'POST', body: payload }); $('udlg').close(); await usersPage(); toast(editId?'Kullanıcı güncellendi':'Kullanıcı oluşturuldu'); }
  catch (error) { toast(error.message); }
  finally { button.disabled = false; }
});
async function toggleCompanyUser(id, active) {
  const user = companyUsers.find(item => item.id === id); if (!user) return;
  if (active && !confirm(`${user.name} hesabı devre dışı bırakılsın mı?`)) return;
  try {
    if (active) await api(`/company/users/${id}`, { method: 'DELETE' });
    else await api(`/company/users/${id}`, { method: 'PUT', body: { is_active: true } });
    await usersPage();
  } catch (error) { toast(error.message); }
}

function listPage(title, heads, rows, add) {
  return `<div class="bar"><h1>${title}</h1><button class="btn" data-add="${add[0]}">${add[1]}</button></div><div class="tw"><table class="ct"><thead><tr>${heads.map(h => `<th>${h}</th>`).join('')}</tr></thead><tbody>${rows.join('')}</tbody></table></div>`;
}
const fleetFilters = { drivers: { q: '', page: 1 }, vehicles: { q: '', page: 1 } };
function crudPage(v) {
  const fs = fleetFilters[v];
  const all = S[v].filter(row => [row.name, row.phone, row.plate, row.model].filter(Boolean).join(' ').toLocaleLowerCase('tr').includes(fs.q.toLocaleLowerCase('tr')));
  const lastPage = Math.max(1, Math.ceil(all.length / 25)); fs.page = Math.min(fs.page, lastPage);
  const rows = all.slice((fs.page - 1) * 25, fs.page * 25);
  const act = (t, id, active = true) => `<td class="td-actions"><button class="btn ghost sm" data-e="${t}" data-id="${id}">Düzenle</button> <button class="btn ghost sm" data-d="${t}" data-id="${id}">${active ? 'Devre dışı' : 'Etkinleştir'}</button>${SESSION.role === 'company_admin' ? ` <button class="btn ghost sm" data-profile="${t === 'driver' ? 'drivers' : 'vehicles'}" data-id="${id}">Kart detayları</button>` : ''}</td>`;
  const m = $('view');
  m.innerHTML = v === 'drivers'
    ? listPage('Şoförler', ['Ad', 'Telefon', 'Araç', 'Son konum', 'İş', ''], rows.map(d => { const x = vOf(d.id);
        const location = d.lastLat != null && d.lastLng != null ? `<a target="_blank" rel="noopener" href="https://maps.google.com/?q=${d.lastLat},${d.lastLng}">Haritada aç</a><div class="mute">${new Intl.DateTimeFormat('tr-TR', { timeZone: SESSION.timezone, dateStyle: 'short', timeStyle: 'short' }).format(new Date(d.lastSeenAt))}</div>` : '<span class="mute">Konum paylaşılmadı</span>';
        return `<tr><td class="t"><span class="av">${ini(d.name)}</span>${esc(d.name)}${d.isActive ? '' : ' <span class="mute">(devre dışı)</span>'}${d.notificationsReady ? '' : ' <span class="mute">(bildirim kurulumu gerekli)</span>'}</td><td>${esc(d.phone)}</td><td>${x ? esc(x.plate) : '<span class="mute">Yok</span>'}</td><td>${location}</td><td>${S.jobs.filter(j => j.driver === d.id).length}</td>${act('driver', d.id, d.isActive)}</tr>`; }), ['driver', 'Şoför ekle'])
    : listPage('Araçlar', SESSION.role === 'company_admin' ? ['Plaka', 'Model', 'Kapasite', 'Km sayacı', 'Tüketim', ''] : ['Plaka', 'Model', 'Kapasite', ''], rows.map(x =>
        `<tr><td class="t">${esc(x.plate)}${x.isActive ? '' : ' <span class="mute">(devre dışı)</span>'}</td><td>${esc(x.model)}</td><td>${x.cap} kişi</td>${SESSION.role === 'company_admin' ? `<td>${x.currentOdometer == null ? '—' : `${Number(x.currentOdometer).toLocaleString('tr-TR')} km`}</td><td>${x.averageFuelConsumption == null ? '—' : `${Number(x.averageFuelConsumption).toLocaleString('tr-TR')} L/100 km`}</td>` : ''}${act('vehicle', x.id, x.isActive)}</tr>`), ['vehicle', 'Araç ekle']);
  m.querySelector('.tw').classList.add('crm-module');
  m.querySelector('.tw').insertAdjacentHTML('beforebegin', `<form class="crm-toolbar" id="fleet-filter"><input name="q" type="search" aria-label="Filo kaydı ara" placeholder="Ad, telefon, plaka veya model ara" value="${esc(fs.q)}"><button class="btn ghost">Ara</button><button class="btn ghost" type="button" id="fleet-reset">Temizle</button><span class="crm-count">${all.length} kayıt</span></form>`);
  m.insertAdjacentHTML('beforeend', `<div class="crm-pagination"><span>Sayfa ${fs.page} / ${lastPage}</span><div><button class="btn ghost" id="fleet-prev" ${fs.page === 1 ? 'disabled' : ''}>Önceki</button><button class="btn ghost" id="fleet-next" ${fs.page === lastPage ? 'disabled' : ''}>Sonraki</button></div></div>`);
  if (!rows.length) m.querySelector('.tw').insertAdjacentHTML('beforeend', '<div class="crm-module-message">Bu filtreyle eşleşen kayıt bulunamadı.</div>');
  $('fleet-filter').onsubmit = e => { e.preventDefault(); fs.q = e.currentTarget.elements.q.value.trim(); fs.page = 1; crudPage(v); };
  $('fleet-reset').onclick = () => { fs.q = ''; fs.page = 1; crudPage(v); };
  $('fleet-prev').onclick = () => { fs.page--; crudPage(v); };
  $('fleet-next').onclick = () => { fs.page++; crudPage(v); };
  m.querySelectorAll('[data-profile]').forEach(b => b.onclick = () => CRM.profile(b.dataset.profile, Number(b.dataset.id)));
  m.querySelectorAll('[data-add]').forEach(b => b.onclick = () => openEdit(b.dataset.add));
  m.querySelectorAll('[data-e]').forEach(b => b.onclick = () => openEdit(b.dataset.e, +b.dataset.id));
  m.querySelectorAll('[data-d]').forEach(b => b.onclick = () => removeItem(b.dataset.d, +b.dataset.id));
}
let ed = null;
function openEdit(type, id) {
  const it = (type === 'driver' ? S.drivers : S.vehicles).find(x => x.id === id) || {};
  ed = { type, id: it.id };
  const F = type === 'driver'
    ? `${!it.id ? '<label>Kullanıcı adı<input name="username" required autocomplete="username"></label><label>İlk şifre<input name="password" type="password" minlength="8" required autocomplete="new-password"></label>' : ''}
       <label>Ad soyad<input name="name" required value="${esc(it.name)}"></label>
       <label>Telefon<input name="phone" type="tel" required placeholder="+90" value="${esc(it.phone)}"></label>
       <label>Araç<select name="vehicle"><option value="">Yok</option>${S.vehicles.filter(v => v.isActive).map(v => `<option value="${v.id}" ${v.id === it.vehicle ? 'selected' : ''}>${esc(v.plate)} · ${esc(v.model)}</option>`).join('')}</select></label>
       ${it.id ? `<label><input name="isActive" type="checkbox" ${it.isActive ? 'checked' : ''}> Hesap etkin</label>` : ''}`
    : `<label>Plaka<input name="plate" required value="${esc(it.plate)}"></label>
       <label>Marka<input name="brand" maxlength="80" value="${esc(it.brand)}"></label>
       <label>Araç tipi<input name="type" maxlength="60" value="${esc(it.type)}"></label>
       <label>Model<input name="model" required value="${esc(it.model)}"></label>
       <label>Kapasite (kişi)<input name="cap" type="number" min="1" max="60" required value="${it.cap || 4}"></label>
       ${it.id ? `<label><input name="isActive" type="checkbox" ${it.isActive ? 'checked' : ''}> Araç etkin</label>` : ''}`;
  $('edt').textContent = (it.id ? 'Düzenle: ' : 'Yeni ') + (type === 'driver' ? 'şoför' : 'araç');
  $('edf').innerHTML = F + '<div class="acts"><button class="btn ghost" type="button" id="edc">Vazgeç</button><button class="btn" type="submit">Kaydet</button></div>';
  $('edc').onclick = () => $('edd').close();
  $('edd').showModal();
}
$('edf').addEventListener('submit', async e => {
  e.preventDefault();
  const f = Object.fromEntries(new FormData(e.currentTarget));
  const button = e.currentTarget.querySelector('[type="submit"]'); button.disabled = true;
  try {
    if (ed.type === 'driver') await saveDriver({ id: ed.id, username: f.username, password: f.password, name: f.name.trim(), phone: f.phone.trim(), vehicle: f.vehicle || null, isActive: !!e.currentTarget.querySelector('[name="isActive"]')?.checked }, !ed.id);
    else await saveVehicle({ id: ed.id, plate: f.plate.trim().toUpperCase(), brand: f.brand.trim(), type: f.type.trim(), model: f.model.trim(), cap: +f.cap, isActive: !!e.currentTarget.querySelector('[name="isActive"]')?.checked }, !ed.id);
    $('edd').close(); await refresh(); toast('Kaydedildi');
  } catch (error) { toast(error.message); }
  finally { button.disabled = false; }
});
async function removeItem(type, id) {
  if (type === 'driver') {
    if (S.jobs.some(j => j.driver === id && !['completed', 'cancelled', 'rejected', 'no_show'].includes(j.status))) return toast('Bu şoförün açık işi var, önce başka şoföre ata');
    if (!confirm('Şoför devre dışı bırakılsın mı?')) return;
    const driver = S.drivers.find(x => x.id === id);
    try { await saveDriver({ ...driver, isActive: !driver.isActive }, false); } catch (error) { return toast(error.message); }
  } else {
    const vehicle = S.vehicles.find(x => x.id === id);
    if (!confirm(vehicle.isActive ? 'Araç devre dışı bırakılsın mı?' : 'Araç yeniden etkinleştirilsin mi?')) return;
    try {
      if (vehicle.isActive) await removeVehicle(id);
      else await saveVehicle({ ...vehicle, isActive: true }, false);
    } catch (error) { return toast(error.message); }
  }
  await refresh();
}

function openJob(id) {
  const j = S.jobs.find(x => x.id === id); if (!j) return; openId = id;
  const d = $('drawer'), locked = ['completed', 'cancelled', 'no_show'].includes(j.status);
  const editable = ['created', 'assigned', 'rejected'].includes(j.status) && ['operator', 'company_admin'].includes(SESSION.role);
  d.innerHTML = `<button class="btn ghost sm" id="x" class="float-right">Kapat</button>
  <h2>${esc(j.code)}</h2><button class="btn ghost" data-greeter-job="${j.id}">Karşılama görevlisi</button><div>${badge(j.status)}</div>${j.seriesId ? `<div class="blk mute">${j.seriesLeg === 'return' ? 'Dönüş transferi' : j.seriesLeg === 'outbound' ? 'Gidiş transferi' : 'Tekrarlı transfer'}${j.seriesFrequency === 'daily' ? ' · Her gün' : j.seriesFrequency === 'weekly' ? ' · Her hafta' : ''} · Seri ${esc(j.seriesId.slice(0, 8))}${j.seriesOccurrence ? ` · ${j.seriesOccurrence}. tekrar` : ''}</div>` : ''}
  ${editable ? '<div class="blk"><button class="btn ghost" id="edit-transfer">Transferi düzenle</button></div>' : ''}
  ${['cancelled', 'completed', 'no_show', 'rejected'].includes(j.status) && ['operator', 'company_admin'].includes(SESSION.role) ? '<div class="blk"><button class="btn ghost" id="revert-status">Son durum değişikliğini geri al</button></div>' : ''}
  <div class="blk"><div class="times grid-2">
    <div class="tb"><small>Alış saati</small><strong>${j.pt}</strong></div><div class="tb dl"><small>En geç bırakış</small><strong>${j.dl}</strong></div></div></div>
  <div class="blk"><div class="route">
    <div class="stop"><small class="mute">Nereden</small><div>${esc(j.from)}</div>${navLinks(j.from, j.fromC)}</div>
    <div class="stop e"><small class="mute">Nereye</small><div>${esc(j.to)}</div>${navLinks(j.to, j.toC)}</div></div></div>
  <div class="blk"><h3>Müşteri</h3><div>${esc(j.name)} · ${j.pax} kişi ${j.flight ? '· ' + esc(j.flight) : ''}</div><div class="mute">${esc(j.phone)}</div></div>
  <div class="blk"><h3>Şoför</h3><select id="asg" ${locked ? 'disabled' : ''}><option value="">Atanmadı</option>
    ${S.drivers.filter(x => x.isActive).map(x => `<option value="${x.id}" ${x.id === j.driver ? 'selected' : ''} ${!x.notificationsReady ? 'disabled' : ''}>${esc(x.name)}${vOf(x.id) ? ' · ' + esc(vOf(x.id).plate) : ''}${x.notificationsReady ? '' : ' · Bildirim kurulumu gerekli'}</option>`).join('')}</select>
    <div class="mute">Atama şoför uygulamasında görünür.</div></div>
  ${j.driver && ['assigned', 'accepted'].includes(j.status) ? `<div class="blk departure-check"><h3>Şoför durum kontrolü</h3><div class="${j.needsDriverCheck ? 'departure-warning' : 'mute'}">${j.departureOverdue ? 'Alış saati geçti; şoför henüz yola çıktığını işaretlemedi.' : j.needsDriverCheck ? 'Alışa 15 dakikadan az kaldı; şoför henüz yola çıktığını işaretlemedi.' : j.status === 'accepted' ? 'Şoför işi kabul etti, yola çıktığını bekliyoruz.' : 'Atama yapıldı; şoförün işi kabul etmesi bekleniyor.'}</div><button class="btn ghost sm" id="remind-driver">Şoföre hatırlatma gönder</button></div>` : ''}
  <div class="blk"><h3>Durum geçmişi</h3><ul class="tl">${j.events.map(e => `<li><span>${(STATUS[e.s] || [e.s])[0]}</span><span class="mute">${e.t}</span></li>`).join('')}</ul></div>
  <div class="blk"><h3>Düzenleme geçmişi</h3><div id="job-edit-history" class="mute">Geçmiş yükleniyor…</div></div>
  ${locked ? '' : '<div class="blk"><button class="btn ghost" id="cn">İşi iptal et</button></div>'}`;
  d.classList.add('open');
  $('x').onclick = closeJob;
  $('edit-transfer') && ($('edit-transfer').onclick = () => openJobEdit(j));
  $('revert-status') && ($('revert-status').onclick = async event => {
    if (!confirm('Son durum değişikliği geri alınsın mı?')) return;
    const button = event.currentTarget; button.disabled = true;
    try { await api(`/jobs/${j.id}/revert-status`, { method: 'POST', body: {} }); await refresh(); toast('Durum değişikliği geri alındı'); if (S.jobs.some(x => x.id === j.id)) openJob(j.id); }
    catch (error) { toast(error.message); button.disabled = false; }
  });
  api(`/jobs/${j.id}/history`).then(result => {
    if (openId !== j.id || !$('job-edit-history')) return;
    const events = result.data || [];
    if (!events.length) { $('job-edit-history').textContent = 'Henüz transfer alanı düzenlenmemiş.'; return; }
    const labels = { pickup_address: 'Alış adresi', pickup_at: 'Alış zamanı', dropoff_address: 'Bırakış adresi', deadline_at: 'Bırakış zamanı', customer_name: 'Müşteri', customer_phone: 'Telefon', pax_count: 'Yolcu sayısı', luggage_count: 'Bagaj sayısı', flight_no: 'Uçuş no', notes: 'Not' };
    $('job-edit-history').innerHTML = events.map(event => {
      const changes = typeof event.changes === 'string' ? JSON.parse(event.changes) : event.changes;
      const when = new Intl.DateTimeFormat('tr-TR', { timeZone: SESSION.timezone, dateStyle: 'short', timeStyle: 'short' }).format(new Date(event.created_at));
      const details = Object.entries(changes).map(([key, change]) => `${esc(labels[key] || key)}: ${esc(change.from ?? '—')} → ${esc(change.to ?? '—')}`).join('<br>');
      return `<div class="finance-history-event"><b>${esc(event.actor_name || 'Kullanıcı silinmiş')}</b><time>${esc(when)}</time><div>${details}</div></div>`;
    }).join('');
  }).catch(error => { if (openId === j.id && $('job-edit-history')) $('job-edit-history').textContent = error.message; });
  $('remind-driver') && ($('remind-driver').onclick = async event => {
    const button = event.currentTarget; button.disabled = true;
    try { const response = await api(`/jobs/${j.id}/remind-driver`, { method: 'POST', body: {} }); toast(response.message); }
    catch (error) { toast(error.message); }
    finally { button.disabled = false; }
  });
  $('asg').onchange = async e => {
    const v = e.target.value ? +e.target.value : null;
    try { await assignJob(j.id, v); await refresh(); toast(v ? `${dName(v)} kişisine atandı` : 'Atama kaldırıldı'); if (S.jobs.some(x => x.id === id)) openJob(id); }
    catch (error) { toast(error.message); }
  };
  $('cn') && ($('cn').onclick = async () => { if (!confirm('İş iptal edilsin mi?')) return; try { await updateJobStatus(j.id, 'cancelled'); await refresh(); toast('İş iptal edildi'); if (S.jobs.some(x => x.id === id)) openJob(id); } catch (error) { toast(error.message); } });
}
function closeJob() { $('drawer').classList.remove('open'); openId = null; }

function openJobEdit(job) {
  const form = $('edit-job-form'); form.reset();
  const setAddress = (name, value, coords) => {
    const input = form.elements[name]; input.value = value;
    input.dataset.lat = coords[0]; input.dataset.lon = coords[1]; input.classList.add('ok');
  };
  setAddress('from', job.from, job.fromC); setAddress('to', job.to, job.toC);
  form.elements.pickupDate.value = dateInTenantZone(job.pickupAt);
  form.elements.deadlineDate.value = dateInTenantZone(job.deadlineAt);
  form.elements.pt.value = job.pt; form.elements.dl.value = job.dl;
  form.elements.name.value = job.name; form.elements.phone.value = job.phone;
  form.elements.pax.value = job.pax; form.elements.luggage.value = job.luggage;
  form.elements.flight.value = job.flight; form.elements.notes.value = job.notes;
  form.elements.noticeChannel.value = job.customer_notice_channel || '';
  form.elements.noticeConsent.checked = !!job.customer_notice_consent_at;
  form.elements.uetdsStatus.value = job.uetds_status || 'not_reported';
  form.elements.uetdsReference.value = job.uetds_reference || '';
  form.elements.uetdsNote.value = job.uetds_note || '';
  $('edit-job-error').hidden = true; $('edit-job-dialog').showModal();
}
$('edit-job-cancel').onclick = () => $('edit-job-dialog').close();
$('edit-job-form').addEventListener('submit', async event => {
  event.preventDefault();
  const form = event.currentTarget, values = Object.fromEntries(new FormData(form));
  const from = form.elements.from, to = form.elements.to, error = $('edit-job-error');
  if (!from.dataset.lat || !to.dataset.lat) { error.textContent = 'Adresleri öneri listesinden yeniden seçin.'; error.hidden = false; return; }
  const pickup = new Date(localDateTimeToUtc(values.pickupDate, values.pt));
  const deadline = new Date(localDateTimeToUtc(values.deadlineDate, values.dl));
  if (deadline <= pickup) { error.textContent = 'Bırakış zamanı alış zamanından sonra olmalı.'; error.hidden = false; return; }
  const button = form.querySelector('[type="submit"]'); button.disabled = true; error.hidden = true;
  try {
    await updateJob(openId, {
      ...values, noticeConsent: form.elements.noticeConsent.checked,
      fromLat: from.dataset.lat, fromLon: from.dataset.lon, toLat: to.dataset.lat, toLon: to.dataset.lon
    });
    await api(`/jobs/${openId}/uetds`, { method: 'PUT', body: {
      status: values.uetdsStatus, reference: values.uetdsReference || null, note: values.uetdsNote || null
    } });
    const editedId = openId; $('edit-job-dialog').close(); await refresh();
    if (S.jobs.some(item => item.id === editedId)) openJob(editedId);
    toast('Transfer bilgileri güncellendi');
  } catch (e) { error.textContent = e.message; error.hidden = false; }
  finally { button.disabled = false; }
});

function openNew() {
  document.querySelector('[name=driver]').innerHTML = '<option value="">Sonra ata</option>' + S.drivers.filter(d => d.isActive).map(d => `<option value="${d.id}" ${!d.notificationsReady ? 'disabled' : ''}>${esc(d.name)}${d.notificationsReady ? '' : ' · Bildirim kurulumu gerekli'}</option>`).join('');
  $('nf').reset(); $('nf').elements.pickupDate.value = jobsDate; $('nf').elements.returnDate.value = jobsDate; $('geo').hidden = true;
  $('nf').elements.pickupDate.dataset.lastValue = $('nf').elements.pickupDate.value;
  $('return-trip-fields').hidden = true; $('nf').elements.returnPickupTime.required = false; $('nf').elements.returnDeadlineTime.required = false; $('nf').elements.returnDate.required = false;
  $('repeat-count-row').hidden = true;
  CRMOps.prepareNewJob();
  $('new-job-price-row').hidden = SESSION.role !== 'company_admin';
  document.querySelectorAll('[data-addr]').forEach(i => { delete i.dataset.lat; i.classList.remove('ok'); }); $('dlg').showModal();
}
$('cancel').onclick = () => $('dlg').close();
$('nf').elements.pickupDate.onchange = event => {
  const date = event.target, returnDate = $('nf').elements.returnDate;
  if (!returnDate.value || returnDate.value === date.dataset.lastValue) returnDate.value = date.value;
  date.dataset.lastValue = date.value;
};
$('return-trip-toggle').onchange = event => {
  const enabled = event.target.checked; $('return-trip-fields').hidden = !enabled;
  for (const field of ['returnDate', 'returnPickupTime', 'returnDeadlineTime']) $('nf').elements[field].required = enabled;
};
$('repeat-frequency').onchange = event => { $('repeat-count-row').hidden = event.target.value === 'none'; };
$('nf').addEventListener('submit', async e => {
  e.preventDefault();
  const f = Object.fromEntries(new FormData(e.target)); const dr = f.driver ? +f.driver : null;
  const [a, b] = ['from', 'to'].map(n => document.querySelector(`[name=${n}]`));
  if (!a.dataset.lat || !b.dataset.lat) { e.preventDefault(); $('geo').hidden = false; $('geo').textContent = 'Alış ve bırakış adresini listeden seçin, böylece harita bağlantısı oluşur.'; return; }
  if (f.dl <= f.pt) { e.preventDefault(); $('geo').hidden = false; $('geo').textContent = 'En geç bırakış saati, alış saatinden sonra olmalı.'; return; }
  if ($('return-trip-toggle').checked) {
    const firstDeadline = new Date(localDateTimeToUtc(f.pickupDate, f.dl));
    const returnPickup = new Date(localDateTimeToUtc(f.returnDate, f.returnPickupTime));
    const returnDeadline = new Date(localDateTimeToUtc(f.returnDate, f.returnDeadlineTime));
    if (returnPickup <= firstDeadline || returnDeadline <= returnPickup) { $('geo').hidden = false; $('geo').textContent = 'Dönüş alış zamanı gidişten sonra, dönüş bırakış zamanı da dönüş alışından sonra olmalı.'; return; }
  }
  f.returnTrip = $('return-trip-toggle').checked;
  const button = e.currentTarget.querySelector('[type="submit"]'); button.disabled = true;
  try {
    const result = await createJob({ ...f, fromLat: a.dataset.lat, fromLon: a.dataset.lon, toLat: b.dataset.lat, toLon: b.dataset.lon });
    $('dlg').close(); jobsDate = f.pickupDate; await refresh(); toast(`${result.created_jobs?.length || 1} transfer oluşturuldu`);
  } catch (error) { $('geo').hidden = false; $('geo').textContent = error.message; }
  finally { button.disabled = false; }
});
addEventListener('hashchange', () => { closeJob(); render(); });
async function refresh() {
  try { S = await load(jobsDate); render(); if (openId && S.jobs.some(j => j.id === openId)) openJob(openId); }
  catch (error) { toast(error.message); }
}
CRM.navigation();
refresh();
setInterval(() => {
  // Do not replace a management form, search or paginated table during editing.
  if (!view().startsWith('crm/') && !document.querySelector('dialog[open]')) refresh();
}, 30000);
