// Adres arama: kayıtlı noktalar + server-side Places proxy.
let placesSessionToken = null;
let placesSearchError = '';
async function searchPlaces(q) {
  let saved = [];
  try {
    const result = await api(`/places?q=${encodeURIComponent(q)}`);
    saved = (result.data || []).map(place => ({ label: place.address || place.name, name: place.name, lat: Number(place.lat), lon: Number(place.lng), saved: true }));
  } catch (e) { placesSearchError = e.message || 'Kayıtlı adresler yüklenemedi.'; }
  let ext = [];
  try {
    if (SESSION?.token) {
      placesSessionToken ||= crypto.randomUUID();
      const result = await api(`/places/autocomplete?q=${encodeURIComponent(q)}&session_token=${encodeURIComponent(placesSessionToken)}`);
      ext = (result.data || []).map(p => ({ label: p.label, gid: p.id }));
      placesSearchError = '';
    }
  } catch (e) { placesSearchError = e.message || 'Dış adres araması şu an kullanılamıyor.'; }
  return saved.concat(ext).slice(0, 7);
}
async function resolvePlace(p) {
  if (p.lat != null) { placesSessionToken = null; return p; }
  const d = await api(`/places/details/${encodeURIComponent(p.gid)}?session_token=${encodeURIComponent(placesSessionToken || '')}`);
  placesSessionToken = null;
  return { ...p, label: d.data.label || p.label, lat: Number(d.data.lat), lon: Number(d.data.lng) };
}

async function savePlace(id, payload) {
  return api(id ? `/places/${id}` : '/places', { method: id ? 'PUT' : 'POST', body: payload });
}
async function deletePlace(id) { return api(`/places/${id}`, { method: 'DELETE' }); }
function addrPicker(input) {
  const box = document.createElement('ul'); box.className = 'sug'; box.hidden = true; box.setAttribute('role', 'listbox');
  input.parentNode.appendChild(box);
  let t, items = [], cur = -1, seq = 0;
  const hide = () => { box.hidden = true; cur = -1; };
  const draw = () => {
    box.innerHTML = items.map((p, i) => `<li role="option" data-i="${i}" class="${i === cur ? 'cur' : ''}">${p.saved ? `<b>Firma kaydı</b><strong>${esc(p.name || p.label)}</strong>${p.name ? `<small>${esc(p.label)}</small>` : ''}` : esc(p.label)}</li>`).join('')
      || `<li class="mute">${esc(placesSearchError || 'Sonuç yok, adresi biraz daha açık yaz')}</li>`;
    box.hidden = false;
  };
  const pick = async p => {
    hide(); const r = await resolvePlace(p).catch(() => null); if (!r) return;
    input.value = r.label; input.dataset.lat = r.lat; input.dataset.lon = r.lon; input.classList.add('ok');
  };
  input.addEventListener('input', () => {
    delete input.dataset.lat; input.classList.remove('ok'); clearTimeout(t);
    const q = input.value.trim(); if (q.length < 3) return hide();
    const id = ++seq;
    t = setTimeout(async () => { const r = await searchPlaces(q); if (id === seq) { items = r; cur = -1; draw(); } }, 350);
  });
  input.addEventListener('keydown', e => {
    if (box.hidden) return;
    if (e.key === 'Escape') { e.preventDefault(); return hide(); }
    if (!items.length) return;
    if (e.key === 'ArrowDown' || e.key === 'ArrowUp') { e.preventDefault(); cur = (cur + (e.key === 'ArrowDown' ? 1 : -1) + items.length) % items.length; draw(); }
    else if (e.key === 'Enter' && cur >= 0) { e.preventDefault(); pick(items[cur]); }
  });
  box.addEventListener('mousedown', e => { const li = e.target.closest('li[data-i]'); if (li) { e.preventDefault(); pick(items[+li.dataset.i]); } });
  input.addEventListener('blur', () => setTimeout(hide, 150));
}
document.querySelectorAll('[data-addr]').forEach(addrPicker);
