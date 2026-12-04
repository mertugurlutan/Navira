/* Web CRM modules; the mobile bundle does not load this file. */
const CRM = (() => {
  let definitions, generation = 0;
  const state = new Map();
  const admin = () => SESSION.role === 'company_admin';
  const schema = async () => definitions || (definitions = (await api('/crm/schema')).data);
  const current = () => (location.hash || '#home').slice(1);
  const link = (key, label) => `<a href="#${key}" data-v="${key}">${esc(label)}</a>`;
  function navigation() {
    const groups = [
      ['Operasyon', [['crm/operations','Operasyonlar'], ['crm/planner','Operasyon planlama'], ['crm/manual','Manuel operasyon'], ['crm/driver-summary','Şoför operasyon özeti'], ['crm/pending','Bekleyen talepler'], ['jobs','Klasik transfer listesi'], ['crm/flight','Uçuş takibi'], ['uetds','U-ETDS takip']]],
      ['İş ve filo', [...(admin() ? [['crm/accounts','Cariler']] : []), ['vehicles','Araçlar'], ['drivers','Şoförler'], ['crm/locations','Lokasyonlar'], ['crm/regions','Bölgeler']]],
      ...(admin() ? [
        ['Sistem', [['crm/settings','Firma ayarları'], ['users','Kullanıcılar'], ['crm/activity','İşlem kayıtları'], ['crm/currencies','Para birimleri'], ['crm/countries','Ülkeler'], ['crm/cities','Şehirler'], ['crm/districts','İlçeler'], ['crm/meeting-points','Buluşma noktaları'], ['crm/account-categories','Cari kategorileri'], ['crm/products','Ürünler'], ['crm/sources','Kaynaklar'], ['crm/penalties','Cezalar'], ['crm/vehicle-categories','Araç kategorileri'], ['crm/statuses','Operasyon durumları'], ['crm/announcements','Push bildirimleri'], ['crm/maintenance-types','Bakım türleri'], ['crm/transaction-categories','İşlem kategorileri']]],
        ['Muhasebe', [['crm/accounting','Alacak ve verecek'], ['crm/cash','Kasa'], ['finance','Harcamalar ve transfer finansı'], ['crm/commercial','Transfer cari ve fiyatları'], ['crm/tariffs','Fiyat tarifeleri'], ['crm/price-rules','Fiyat kuralları'], ['crm/ledger','Kasa ve şoför hesapları'], ['reports','Operasyon raporları']]],
        ['Raporlar', [['crm/accounting-report','Muhasebe raporu'], ['reports','Operasyon raporu'], ['crm/account-report','Cari raporu'], ['crm/driver-report','Şoför raporu'], ['crm/vehicle-report','Araç raporu']]],
        ['Bağlantılar', [['integrations','Entegrasyonlar'], ['crm/connections','Firma servis ayarları'], ['crm/import','Toplu aktarım'], ['crm/documents','Belge arşivi'], ['crm/alerts','Belge uyarıları'], ['crm/site-content','Web içerikleri']]],
      ] : [])
    ];
    document.querySelector('.crm-nav').innerHTML = link('home','Genel bakış') + groups.map(([label, items]) => `<details class="crm-nav-group" ${items.some(([key]) => key === current()) || label === 'İş ve filo' ? 'open' : ''}><summary>${label}</summary><div>${items.map(([key,label]) => link(key,label)).join('')}</div></details>`).join('') + `<div class="crm-mobile-links">${[['jobs','Transferler'],['drivers','Şoförler'],['vehicles','Araçlar'],['uetds','U-ETDS']].map(([k,l]) => link(k,l)).join('')}</div>`;
    syncNav();
  }
  function syncNav() {
    document.querySelectorAll('.crm-nav [data-v]').forEach(a => {
      a.classList.toggle('on', a.dataset.v === current());
      if (a.dataset.v === current()) { a.setAttribute('aria-current','page'); const group = a.closest('details'); if (group) group.open = true; }
      else a.removeAttribute('aria-current');
    });
  }
  function header(title, description, actions = '') {
    return `<div class="crm-page-head"><div><div class="crm-eyebrow">FİRMA ÇALIŞMA ALANI</div><h1>${esc(title)}</h1><p>${esc(description)}</p></div><div class="crm-page-actions">${actions}</div></div>`;
  }
  function errorPage(error, retry) {
    const main = $('view');
    main.innerHTML = `<section class="crm-panel crm-module-message" role="alert"><h2>Veriler yüklenemedi</h2><p>${esc(error.message)}</p><button class="btn" id="crm-retry">Tekrar dene</button></section>`;
    $('crm-retry').onclick = retry;
  }
  async function options(fields) {
    const result = {};
    await Promise.all([...new Set(fields.filter(f => f.type === 'reference').map(f => f.resource))].map(async kind => {
      // Only resource definitions visible to the current role are requested.
      if (['accounts','tariffs','price-rules','site-content'].includes(kind) && !admin()) { result[kind] = []; return; }
      result[kind] = (await apiAllPages(`/crm/records/${kind}`, 200)).data;
    }));
    return result;
  }
  function value(row, field, refs) {
    const v = row[field.key];
    if (v === null || v === undefined || v === '') return '—';
    if (field.type === 'reference') return refs[field.resource]?.find(r => String(r.id) === String(v))?.name || 'Kayıt bulunamadı';
    if (field.type === 'select') return field.options[v] || v;
    return String(v);
  }
  function pagination(meta) {
    return `<div class="crm-pagination"><span>${meta.total} kayıt · Sayfa ${meta.current_page} / ${meta.last_page}</span><div><button class="btn ghost sm" id="crm-prev" ${meta.current_page <= 1 ? 'disabled' : ''}>Önceki</button><button class="btn ghost sm" id="crm-next" ${meta.current_page >= meta.last_page ? 'disabled' : ''}>Sonraki</button></div></div>`;
  }
  async function records(kind) {
    const ticket = ++generation, route = current(), main = $('view');
    const filters = state.get(kind) || { q:'', active:'', page:1 }; state.set(kind, filters);
    main.innerHTML = header('Kayıtlar', 'Veriler yükleniyor…');
    try {
      const def = (await schema()).resources[kind];
      if (!def) throw new Error('Bu modül bulunamadı.');
      if (['accounts','tariffs','price-rules','site-content'].includes(kind) && !admin()) throw new Error('Cari kayıtları için firma yöneticisi yetkisi gerekli.');
      const params = new URLSearchParams({ q:filters.q, active:filters.active, page:filters.page, per_page:25 });
      const [response, refs] = await Promise.all([api(`/crm/records/${kind}?${params}`), options(def.fields)]);
      if (ticket !== generation || route !== current()) return;
      const rows = response.data, meta = response.meta;
      const fields = def.columns.map(key => def.fields.find(f => f.key === key));
      main.innerHTML = header(def.title, def.description || `${def.title} kayıtlarını firmanıza özel yönetin.`, `${admin() ? '<button class="btn" id="crm-create">Yeni kayıt</button>' : ''}`) +
        `<section class="crm-panel crm-module"><form class="crm-toolbar" id="crm-filter"><label class="crm-search-label"><span class="sr-only">Kayıt ara</span><input name="q" type="search" placeholder="Ad veya kod ile ara…" value="${esc(filters.q)}"></label>${def.storage !== 'places' ? `<label>Durum<select name="active"><option value="">Tümü</option><option value="1" ${filters.active === '1' ? 'selected' : ''}>Aktif</option><option value="0" ${filters.active === '0' ? 'selected' : ''}>Pasif</option></select></label>` : ''}<button class="btn ghost" type="submit">Filtrele</button><button class="btn ghost" type="button" id="crm-reset">Temizle</button><span class="crm-count">${meta.total} kayıt</span></form>
        <div class="tw"><table class="ct"><thead><tr>${fields.map(f => `<th>${esc(f.label)}</th>`).join('')}${def.storage !== 'places' ? '<th>Durum</th>' : ''}${admin() ? '<th>İşlemler</th>' : ''}</tr></thead><tbody>${rows.map(row => `<tr>${fields.map((f,i) => `<td data-label="${esc(f.label)}">${i === 0 ? '<strong>' : ''}${esc(value(row,f,refs))}${i === 0 ? '</strong>' : ''}</td>`).join('')}${def.storage !== 'places' ? `<td><span class="crm-status ${row.is_active ? 'active' : ''}">${row.is_active ? 'Aktif' : 'Pasif'}</span></td>` : ''}${admin() ? `<td class="td-actions"><button class="btn ghost sm" data-crm-edit="${row.id}">Düzenle</button><button class="btn ghost sm" data-crm-delete="${row.id}">Sil</button></td>` : ''}</tr>`).join('')}</tbody></table>${rows.length ? '' : '<div class="crm-module-message"><h2>Kayıt bulunamadı</h2><p>Filtrelerinizi temizleyin veya yeni bir kayıt ekleyin.</p></div>'}</div>${pagination(meta)}</section>`;
      $('crm-filter').onsubmit = e => { e.preventDefault(); const data = new FormData(e.currentTarget); filters.q = String(data.get('q')).trim(); filters.active = String(data.get('active') || ''); filters.page = 1; records(kind); };
      $('crm-reset').onclick = () => { state.delete(kind); records(kind); };
      $('crm-prev').onclick = () => { filters.page--; records(kind); };
      $('crm-next').onclick = () => { filters.page++; records(kind); };
      if (admin()) {
        $('crm-create').onclick = () => edit(kind,def,{},refs);
        main.querySelectorAll('[data-crm-edit]').forEach(b => b.onclick = () => edit(kind,def,rows.find(r => r.id === Number(b.dataset.crmEdit)),refs));
        main.querySelectorAll('[data-crm-delete]').forEach(b => b.onclick = () => confirmDelete(kind, rows.find(r => r.id === Number(b.dataset.crmDelete)), filters));
      }
    } catch (e) { if (ticket === generation && route === current()) errorPage(e, () => records(kind)); }
  }
  function fieldHtml(f, row, refs) {
    const attrs = `name="${f.key}" ${f.required ? 'required' : ''}`;
    const val = row[f.key] ?? '';
    let input;
    if (f.type === 'reference' || f.type === 'select') {
      const choices = f.type === 'reference' ? (refs[f.resource] || []).filter(r => r.is_active || String(r.id) === String(val)).map(r => [r.id,r.name]) : Object.entries(f.options);
      input = `<select ${attrs}><option value="">Seçiniz</option>${choices.map(([k,v]) => `<option value="${esc(k)}" ${String(k) === String(val) ? 'selected' : ''}>${esc(v)}</option>`).join('')}</select>`;
    } else if (f.type === 'textarea') input = `<textarea ${attrs} rows="3" maxlength="${f.key === 'address' ? 255 : 3000}">${esc(val)}</textarea>`;
    else input = `<input ${attrs} type="${f.type}" value="${esc(val)}" ${f.type === 'number' ? `step="${f.step || 1}" ${f.min !== undefined ? `min="${f.min}"` : ''} ${f.max !== undefined ? `max="${f.max}"` : ''}` : 'maxlength="255"'}>`;
    return `<label class="${f.type === 'textarea' ? 'crm-field-wide' : ''}">${esc(f.label)}${f.required ? ' *' : ''}${input}</label>`;
  }
  function dialog() {
    let d = $('crm-editor');
    if (!d) { d = document.createElement('dialog'); d.id = 'crm-editor'; d.className = 'crm-editor'; document.body.append(d); }
    return d;
  }
  function buildForm(title, subtitle, fields, row, refs, save, active = false) {
    const d = dialog();
    d.innerHTML = `<div class="crm-editor-head"><div><h2 id="crm-editor-title">${esc(title)}</h2><p>${esc(subtitle)}</p></div><button type="button" class="btn ghost" id="crm-close" aria-label="Formu kapat">×</button></div><form id="crm-editor-form"><div class="crm-form-grid">${fields.map(f => fieldHtml(f,row,refs)).join('')}${active ? `<label class="crm-field-wide"><span><input name="is_active" type="checkbox" ${row.is_active !== false ? 'checked' : ''}> Kayıt aktif</span></label>` : ''}</div><p id="crm-form-error" class="warn" role="alert" hidden></p><div class="crm-editor-actions"><button type="button" class="btn ghost" id="crm-cancel">Vazgeç</button><button class="btn" type="submit">Kaydet</button></div></form>`;
    d.setAttribute('aria-labelledby','crm-editor-title');
    $('crm-close').onclick = $('crm-cancel').onclick = () => d.close();
    const form = $('crm-editor-form');
    form.onsubmit = async e => {
      e.preventDefault();
      const button = form.querySelector('[type=submit]'), err = $('crm-form-error');
      button.disabled = true; err.hidden = true;
      const data = {};
      for (const f of fields) {
        let v = form.elements[f.key].value.trim();
        data[f.key] = v === '' ? null : ['number','reference'].includes(f.type) ? Number(v) : v;
      }
      if (active) data.is_active = form.elements.is_active.checked;
      try { await save(data); d.close(); toast('Kayıt kaydedildi'); }
      catch (e) { err.textContent = e.message; err.hidden = false; }
      finally { button.disabled = false; }
    };
    d.showModal();
  }
  function edit(kind, def, row, refs) {
    if (kind === 'meeting-points' && !row.id) row = {type:'meeting'};
    buildForm(row.id ? `${def.title} · Düzenle` : `${def.title} · Yeni kayıt`, 'Yıldızlı alanlar zorunludur.', def.fields, row, refs, async data => {
      await api(`/crm/records/${kind}${row.id ? '/'+row.id : ''}`, {method: row.id ? 'PUT' : 'POST', body:data});
      if (current() === 'crm/'+kind) await records(kind);
    }, def.storage !== 'places');
  }
  function confirmDelete(kind, row, filters) {
    const d = dialog();
    d.innerHTML = `<div class="crm-editor-head"><h2 id="crm-editor-title">Kaydı sil</h2></div><p>${esc(row.name)} kaydı silinecek. Kullanılan tanımlar silinemez; pasife alabilirsiniz.</p><p class="warn" id="crm-delete-error" role="alert" hidden></p><div class="crm-editor-actions"><button class="btn ghost" id="crm-cancel">Vazgeç</button><button class="btn" id="crm-confirm">Sil</button></div>`;
    $('crm-cancel').onclick = () => d.close();
    $('crm-confirm').onclick = async e => {
      e.target.disabled = true;
      try { await api(`/crm/records/${kind}/${row.id}`, {method:'DELETE'}); d.close(); filters.page = 1; if (current() === 'crm/'+kind) records(kind); toast('Kayıt silindi'); }
      catch (e) { $('crm-delete-error').textContent = e.message; $('crm-delete-error').hidden = false; }
      finally { if ($('crm-confirm')) $('crm-confirm').disabled = false; }
    };
    d.showModal();
  }
  async function profile(entity, id) {
    try {
      const def = (await schema()).profiles[entity];
      const [result, refs] = await Promise.all([api(`/crm/profiles/${entity}/${id}`), options(def.fields)]);
      buildForm(def.title, 'Temel bilgiler için listeden Düzenle seçeneğini kullanın. Bu detaylar yalnızca web yönetiminde görünür.', def.fields, result.data, refs, data => api(`/crm/profiles/${entity}/${id}`, {method:'PUT',body:data}));
    } catch (e) { toast(e.message); }
  }
  async function activity() {
    const ticket = ++generation, filters = state.get('activity') || {q:'',page:1}; state.set('activity',filters);
    $('view').innerHTML = header('İşlem kayıtları','Kayıtlar yükleniyor…');
    try {
      const result = await api('/crm/activity?'+new URLSearchParams(filters));
      if (ticket !== generation || current() !== 'crm/activity') return;
      $('view').innerHTML = header('İşlem kayıtları','Bu özellik devreye alındıktan sonraki başarılı yönetim işlemleri. Parolalar ve form içerikleri kaydedilmez.') + `<section class="crm-panel crm-module"><form class="crm-toolbar" id="crm-filter"><input name="q" type="search" aria-label="Kullanıcı veya işlem ara" placeholder="Kullanıcı veya işlem ara" value="${esc(filters.q)}"><button class="btn ghost">Ara</button></form><div class="tw"><table><thead><tr><th>Zaman</th><th>Kullanıcı</th><th>İşlem</th><th>Kaynak</th><th>Sonuç</th></tr></thead><tbody>${result.data.map(r => `<tr><td>${esc(r.created_at)}</td><td>${esc(r.actor_name)}</td><td>${esc({POST:'Oluştur / çalıştır',PUT:'Güncelle',DELETE:'Sil / pasifleştir'}[r.method] || r.method)}</td><td>${esc(r.resource)}</td><td>${r.status}</td></tr>`).join('')}</tbody></table>${result.data.length ? '' : '<div class="crm-module-message">Henüz işlem kaydı yok.</div>'}</div>${pagination(result.meta)}</section>`;
      $('crm-filter').onsubmit = e => { e.preventDefault();filters.q = e.currentTarget.elements.q.value.trim();filters.page = 1;activity(); };
      $('crm-prev').onclick = () => {filters.page--;activity();}; $('crm-next').onclick = () => {filters.page++;activity();};
    } catch (e) { if (ticket === generation && current() === 'crm/activity') errorPage(e,activity); }
  }
  async function settings() {
    const ticket = ++generation;
    $('view').innerHTML = header('Firma ayarları','Ayarlar yükleniyor…');
    try {
      const {data} = await api('/company/settings');
      if (ticket !== generation || current() !== 'crm/settings') return;
      $('view').innerHTML = header('Firma ayarları','Firma bilgileri ve kişisel veri saklama süresi.') + `<section class="crm-panel crm-settings"><form id="crm-settings-form"><div class="crm-form-grid"><label>Firma adı<input value="${esc(data.name)}" readonly></label><label>Saat dilimi<input value="${esc(data.timezone)}" readonly></label><label>Veri saklama süresi (ay)<input name="months" type="number" min="1" max="240" value="${data.data_retention_months || ''}" placeholder="Tanımlı değil"></label></div><p>Boş bırakırsanız otomatik veri saklama süresi tanımlanmaz. Firma adı ve saat dilimi platform yönetiminden değiştirilir.</p><p id="crm-settings-error" role="alert" class="warn" hidden></p><button type="submit" class="btn">Ayarları kaydet</button></form></section>`;
      $('crm-settings-form').onsubmit = async e => {
        e.preventDefault(); const button = e.currentTarget.querySelector('button'); button.disabled = true;
        try { const v = e.currentTarget.elements.months.value; await api('/company/settings',{method:'PUT',body:{data_retention_months:v ? Number(v) : null}}); toast('Ayarlar kaydedildi'); }
        catch (e) { $('crm-settings-error').textContent = e.message; $('crm-settings-error').hidden = false; }
        finally {button.disabled = false;}
      };
    } catch (e) { if (ticket === generation && current() === 'crm/settings') errorPage(e,settings); }
  }
  async function announcements() {
    const ticket = ++generation;
    $('view').innerHTML = header('Push bildirimleri','Bildirim geçmişi yükleniyor…');
    try {
      const result = await api('/crm/announcements');
      if (ticket !== generation || current() !== 'crm/announcements') return;
      const audiences = {all:'Tüm kullanıcılar',driver:'Şoförler',operator:'Operatörler',company_admin:'Firma yöneticileri'};
      const labels = {queued:'Kuyrukta',processing:'Gönderiliyor',accepted:'Servis kabul etti',partial:'Kısmen kabul edildi',failed:'Başarısız'};
      $('view').innerHTML = header('Push bildirimleri','Yalnızca bildirim izni ve kayıtlı cihazı bulunan aktif kullanıcılara gönderilir.') + `<section class="crm-panel crm-settings"><form id="crm-announcement-form"><div class="crm-form-grid"><label class="crm-field-wide">Alıcı grubu<select name="audience">${Object.entries(audiences).map(([k,v]) => `<option value="${k}">${v} · ${result.recipients[k]} kullanıcı</option>`).join('')}</select></label><label class="crm-field-wide">Başlık<input name="title" required maxlength="120"></label><label class="crm-field-wide">Mesaj<textarea name="body" required maxlength="2000" rows="4"></textarea></label><label class="crm-field-wide"><span><input type="checkbox" required> Seçtiğim gruba bu bildirimin gönderilmesini onaylıyorum.</span></label></div><p>Gönderim kuyruk çalışanı üzerinden yapılır. Servisin kabul etmesi, bildirimin cihazda okunduğu anlamına gelmez.</p><p role="alert" class="warn" id="crm-announcement-error" hidden></p><button class="btn" type="submit">Bildirimi gönder</button></form></section><section class="crm-panel crm-module" style="margin-top:20px"><div class="crm-toolbar"><h2>Son 30 gönderim</h2><button class="btn ghost" id="crm-announcement-refresh">Yenile</button></div><div class="tw"><table><thead><tr><th>Başlık</th><th>Grup</th><th>Durum</th><th>Kabul / hata</th><th>Zaman</th></tr></thead><tbody>${result.data.map(r => `<tr><td>${esc(r.title)}</td><td>${esc(audiences[r.audience])}</td><td>${esc(labels[r.status] || r.status)}</td><td>${r.accepted} / ${r.rejected}</td><td>${esc(r.created_at)}</td></tr>`).join('')}</tbody></table>${result.data.length ? '' : '<div class="crm-module-message">Henüz bildirim gönderilmedi.</div>'}</div></section>`;
      $('crm-announcement-refresh').onclick = announcements;
      $('crm-announcement-form').onsubmit = async e => {
        e.preventDefault(); const form = e.currentTarget, button = form.querySelector('button'); button.disabled = true;
        try {
          await api('/crm/announcements', {method:'POST',body:{audience:form.elements.audience.value,title:form.elements.title.value.trim(),body:form.elements.body.value.trim()}});
          toast('Gönderim kuyruğa alındı'); await announcements();
        } catch (e) { if ($('crm-announcement-error')) { $('crm-announcement-error').textContent=e.message;$('crm-announcement-error').hidden=false; } }
        finally {button.disabled=false;}
      };
    } catch (e) { if (ticket === generation && current() === 'crm/announcements') errorPage(e,announcements); }
  }
  function statuses() {
    $('view').innerHTML = header('Operasyon durumları','Bu durumlar transfer iş akışına bağlıdır. Buradan yeni durum eklenmez; transfer ekranından güncellenir.') + `<section class="crm-panel"><div class="tw"><table><thead><tr><th>Durum</th><th>Sistem kodu</th></tr></thead><tbody>${Object.entries(STATUS).map(([key,[label]]) => `<tr><td>${esc(label)}</td><td>${esc(key)}</td></tr>`).join('')}</tbody></table></div></section>`;
  }
  function render(route) {
    syncNav();
    if (CRMOps.render(route)) return true;
    if (!route.startsWith('crm/')) { ++generation; return false; }
    const kind = route.slice(4);
    if (['activity','settings','statuses','announcements'].includes(kind) && !admin()) { errorPage(new Error('Firma yöneticisi yetkisi gerekli.'), () => { location.hash = '#home'; }); return true; }
    if (kind === 'announcements') announcements(); else if (kind === 'activity') activity(); else if (kind === 'settings') settings(); else if (kind === 'statuses') statuses(); else records(kind);
    return true;
  }
  return {navigation,syncNav,render,profile,header,pagination,options,buildForm};
})();
