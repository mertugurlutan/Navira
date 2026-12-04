// Saat seçici: elle yazılabilir alan + saat/dakika ızgarası. Alış saati seçilince "en geç bırakış" boşsa +1 saat doldurur.
function timePicker(inp) {
  const box = document.createElement('div'); box.className = 'tp'; box.hidden = true; inp.parentNode.appendChild(box);
  const p2 = n => String(n).padStart(2, '0');
  const cur = () => (/^\d\d:\d\d$/.test(inp.value) ? inp.value.split(':') : [null, null]);
  const draw = () => {
    const [h, m] = cur();
    box.innerHTML = '<div class="tpg">' + [...Array(24).keys()].map(i => `<button type="button" data-h="${p2(i)}" class="${p2(i) === h ? 'on' : ''}">${p2(i)}</button>`).join('') +
      '</div><div class="tpl">Dakika</div><div class="tpg">' + [...Array(12).keys()].map(i => `<button type="button" data-m="${p2(i * 5)}" class="${p2(i * 5) === m ? 'on' : ''}">${p2(i * 5)}</button>`).join('') + '</div>';
  };
  const set = (h, m) => {
    inp.value = h + ':' + m; inp.dispatchEvent(new Event('input', { bubbles: true }));
    const nx = inp.dataset.plus && inp.form.elements[inp.dataset.plus];
    if (nx && (!nx.value || nx.dataset.auto === nx.value)) { const t = (+h * 60 + +m + 60) % 1440; nx.value = nx.dataset.auto = p2(Math.floor(t / 60)) + ':' + p2(t % 60); } // elle değiştirilmişse dokunma
  };
  const open = () => { draw(); box.hidden = false; };
  if (window.matchMedia && matchMedia('(pointer:coarse)').matches) inp.inputMode = 'none'; // telefonda klavye yerine seçici
  inp.addEventListener('focus', open); inp.addEventListener('click', open);
  inp.addEventListener('input', () => { if (!box.hidden) draw(); });
  inp.addEventListener('blur', () => {
    const v = inp.value.replace(/\D/g, ''); // 1430 yazılırsa 14:30 yap
    if (/^\d{3,4}$/.test(v)) { const s = v.padStart(4, '0'); inp.value = s.slice(0, 2) + ':' + s.slice(2); }
    setTimeout(() => { box.hidden = true; }, 120);
  });
  inp.addEventListener('keydown', e => { if (e.key === 'Escape' && !box.hidden) { e.preventDefault(); box.hidden = true; } });
  box.addEventListener('mousedown', e => {
    e.preventDefault(); const b = e.target.closest('button'); if (!b) return;
    const [h, m] = cur();
    if (b.dataset.h) { set(b.dataset.h, m || '00'); draw(); } else { set(h || '12', b.dataset.m); box.hidden = true; }
  });
  document.addEventListener('mousedown', e => { if (!box.contains(e.target) && e.target !== inp) box.hidden = true; });
}
document.querySelectorAll('[data-time]').forEach(timePicker);
