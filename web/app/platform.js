const PLATFORM_API = (window.API_BASE || '/api/v1').replace(/\/api\/v1\/?$/, '/api/platform/v1');
const tokenKey = 'artius_platform_token_v1';
let platformToken = sessionStorage.getItem(tokenKey) || '';
let editingTenant = null;
const $p = id => document.getElementById(id);
const escP = value => String(value ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

async function platformRequest(path, options = {}) {
  const headers = { Accept: 'application/json' };
  if (platformToken) headers.Authorization = `Bearer ${platformToken}`;
  if (options.body !== undefined) headers['Content-Type'] = 'application/json';
  const response = await fetch(PLATFORM_API + path, { method: options.method || 'GET', headers, body: options.body === undefined ? undefined : JSON.stringify(options.body) });
  const text = await response.text(); let data = {};
  try { data = text ? JSON.parse(text) : {}; } catch (_) { data = {}; }
  if (!response.ok) {
    const validation = data.errors && Object.values(data.errors).flat()[0];
    if (response.status === 401) showLogin();
    throw new Error(String(validation || data.message || `İstek başarısız (${response.status}).`));
  }
  return data;
}

function showLogin() {
  platformToken = ''; sessionStorage.removeItem(tokenKey);
  $p('platform-dashboard').hidden = true; $p('platform-login').hidden = false;
}

async function showDashboard() {
  $p('platform-login').hidden = true; $p('platform-dashboard').hidden = false;
  try {
    const me = await platformRequest('/me');
    $p('platform-user').textContent = me.user.name;
    await loadTenants();
  } catch (_) { showLogin(); }
}

async function loadTenants() {
  const result = await platformRequest('/tenants');
  const rows = result.data || [];
  const adminsByTenant = await Promise.all(rows.map(async tenant => {
    try {
      const admins = await platformRequest(`/tenants/${encodeURIComponent(tenant.id)}/admins`);
      return admins.data || [];
    } catch (_) {
      return null;
    }
  }));
  const adminMarkup = (admins) => `<div><div class="mute">Firma yöneticisi</div>${admins === null
    ? '<span class="mute">Bilgi alınamadı</span>'
    : admins.length
      ? admins.map(admin => `<div><b>${escP(admin.name)}</b><div class="mute">@${escP(admin.username)} · ${admin.is_active ? 'Etkin' : 'Devre dışı'}</div></div>`).join('')
      : '<span class="mute">Yönetici kaydı yok</span>'}</div>`;
  const tenants = rows.map((tenant, index) => ({ ...tenant, admins: adminsByTenant[index] }));
  $p('tenant-list').innerHTML = tenants.length ? `<div class="tw"><table class="ct"><thead><tr><th>Firma</th><th>Firma yöneticisi</th><th>Durum</th><th>Plan</th><th>Etkin kullanıcı</th><th>Etkin şoför</th><th>Saat dilimi</th><th></th></tr></thead><tbody>${tenants.map(t => `<tr><td><b>${escP(t.name)}</b><div class="mute">${escP(t.id)}</div></td><td>${adminMarkup(t.admins)}</td><td>${escP(t.status)}</td><td>${escP(t.plan)}</td><td>${Number(t.max_users)}</td><td>${Number(t.max_drivers)}</td><td>${escP(t.timezone)}</td><td><button class="btn ghost sm" data-tenant-edit="${escP(t.id)}">Düzenle</button></td></tr>`).join('')}</tbody></table></div>` : '<div class="empty">Henüz firma eklenmemiş.</div>';
  $p('tenant-list').querySelectorAll('[data-tenant-edit]').forEach(button => button.onclick = () => openTenantEdit(tenants.find(t => t.id === button.dataset.tenantEdit)));
}

function openTenantEdit(tenant) {
  if (!tenant) return;
  editingTenant = tenant.id;
  const form = $p('tenant-edit-form');
  for (const key of ['name', 'status', 'plan', 'max_users', 'max_drivers', 'timezone']) form.elements[key].value = tenant[key] ?? '';
  const admin = Array.isArray(tenant.admins) ? tenant.admins[0] : null;
  form.elements.admin_user_id.value = admin?.id || '';
  form.elements.admin_username.value = admin?.username || '';
  form.elements.admin_name.value = admin?.name || '';
  form.elements.admin_password.value = '';
  form.elements.admin_password.required = !admin;
  $p('tenant-admin-note').textContent = admin
    ? 'Yeni şifre belirlemek istemiyorsanız boş bırakın; mevcut şifre korunur.'
    : 'Bu firmada yönetici hesabı yok. Yeni yönetici oluşturmak için en az 8 karakterli bir şifre girin.';
  $p('tenant-edit-error').textContent = '';
  $p('tenant-edit-dialog').showModal();
}

$p('platform-login-form').addEventListener('submit', async event => {
  event.preventDefault();
  const form = event.currentTarget; const submit = form.querySelector('[type="submit"]'); submit.disabled = true;
  $p('platform-login-error').textContent = '';
  try {
    const values = Object.fromEntries(new FormData(form));
    const secondFactor = String(values.two_factor_code || '').trim();
    delete values.two_factor_code;
    if (/^[0-9]{6}$/.test(secondFactor)) values.otp = secondFactor;
    else values.recovery_code = secondFactor;
    const result = await platformRequest('/auth/login', { method: 'POST', body: values });
    platformToken = result.token; sessionStorage.setItem(tokenKey, platformToken); form.reset();
    await showDashboard();
  } catch (error) { $p('platform-login-error').textContent = error.message; }
  finally { submit.disabled = false; }
});

$p('tenant-create-form').addEventListener('submit', async event => {
  event.preventDefault();
  const form = event.currentTarget; const button = form.querySelector('[type="submit"]'); button.disabled = true;
  $p('tenant-create-error').textContent = '';
  const values = Object.fromEntries(new FormData(form));
  values.max_users = Number(values.max_users); values.max_drivers = Number(values.max_drivers);
  try {
    await platformRequest('/tenants', { method: 'POST', body: values });
    form.reset(); form.elements.max_users.value = 20; form.elements.max_drivers.value = 10; form.elements.timezone.value = 'Europe/Istanbul';
    await loadTenants();
    alert('Firma, ayrı veritabanı ve ilk firma yöneticisi oluşturuldu. İlk giriş bilgilerini güvenli kanaldan iletin.');
  } catch (error) { $p('tenant-create-error').textContent = error.message; }
  finally { button.disabled = false; }
});

$p('tenant-edit-form').addEventListener('submit', async event => {
  event.preventDefault();
  const form = event.currentTarget; const button = form.querySelector('[type="submit"]'); button.disabled = true;
  $p('tenant-edit-error').textContent = '';
  const values = Object.fromEntries(new FormData(form)); values.max_users = Number(values.max_users); values.max_drivers = Number(values.max_drivers);
  values.admin_user_id = values.admin_user_id ? Number(values.admin_user_id) : null;
  values.admin_username = values.admin_username.trim().toLowerCase(); values.admin_name = values.admin_name.trim();
  try { await platformRequest(`/tenants/${encodeURIComponent(editingTenant)}`, { method: 'PUT', body: values }); $p('tenant-edit-dialog').close(); await loadTenants(); }
  catch (error) { $p('tenant-edit-error').textContent = error.message; }
  finally { button.disabled = false; }
});

$p('tenant-edit-cancel').onclick = () => $p('tenant-edit-dialog').close();
$p('platform-logout').onclick = async () => { try { await platformRequest('/auth/logout', { method: 'POST' }); } catch (_) {} showLogin(); };

if (platformToken) showDashboard(); else showLogin();
