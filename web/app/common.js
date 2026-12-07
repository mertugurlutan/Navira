// API client shared by the operator and driver pages.
const API_BASE = (window.API_BASE || '/api/v1').replace(/\/$/, '');
let SESSION = null;
try { SESSION = JSON.parse(sessionStorage.getItem('tr_session') || 'null'); } catch (_) { sessionStorage.removeItem('tr_session'); }

const STATUS = {
  created: ['Şoför bekliyor', 's-new'], assigned: ['Atandı', 's-as'], accepted: ['Kabul edildi', 's-as'],
  on_the_way: ['Yolda', 's-go'], arrived: ['Varış noktasında', 's-go'], picked_up: ['Yolcu alındı', 's-go'],
  completed: ['Tamamlandı', 's-ok'], rejected: ['Reddedildi', 's-new'], cancelled: ['İptal', 's-ok'], no_show: ['Yolcu bulunamadı', 's-ok']
};

function setSession(value) {
  SESSION = value;
  if (value) sessionStorage.setItem('tr_session', JSON.stringify(value));
  else sessionStorage.removeItem('tr_session');
}

function requireRole(role) {
  const allowed = role === 'ops' ? ['operator', 'company_admin'] : [role];
  if (!SESSION?.token || !allowed.includes(SESSION.role)) {
    setSession(null);
    location.replace('/login.html');
    throw new Error('Giriş gerekli');
  }
}

async function api(path, options = {}) {
  const headers = { Accept: 'application/json', ...(options.headers || {}) };
  const init = { method: options.method || 'GET', headers };
  if (options.body !== undefined) {
    headers['Content-Type'] = 'application/json';
    init.body = JSON.stringify(options.body);
  }
  if (SESSION?.token && options.auth !== false) headers.Authorization = 'Bearer ' + SESSION.token;

  let response;
  try {
    response = await fetch(API_BASE + path, init);
  } catch (_) {
    throw new Error('Sunucuya bağlanılamadı. API adresini ve sunucu durumunu kontrol edin.');
  }
  const raw = await response.text();
  let data = {};
  try { data = raw ? JSON.parse(raw) : {}; } catch (_) { data = { message: raw.slice(0, 300) }; }

  if (response.status === 401 && options.auth !== false) {
    setSession(null);
    location.replace('/login.html');
  }
  if (!response.ok) {
    const validationMessage = data.errors && Object.values(data.errors).flat()[0];
    throw new Error(validationMessage || data.message || `İstek başarısız (${response.status}).`);
  }
  return data;
}

async function apiFile(path, formData, method = 'POST') {
  if (method !== 'POST') formData.set('_method', method);
  const headers = { Accept: 'application/json' };
  if (SESSION?.token) headers.Authorization = 'Bearer ' + SESSION.token;
  let response;
  try { response = await fetch(API_BASE + path, { method: 'POST', headers, body: formData }); }
  catch (_) { throw new Error('Sunucuya bağlanılamadı. API adresini ve sunucu durumunu kontrol edin.'); }
  const raw = await response.text(); let data = {};
  try { data = raw ? JSON.parse(raw) : {}; } catch (_) { data = { message: raw.slice(0, 300) }; }
  if (response.status === 401) { setSession(null); location.replace('/login.html'); }
  if (!response.ok) throw new Error((data.errors && Object.values(data.errors).flat()[0]) || data.message || `İstek başarısız (${response.status}).`);
  return data;
}

async function login(username, password, client = 'web', secondFactor = '') {
  const body = { username: username.trim().toLowerCase(), password, client };
  const factor = String(secondFactor || '').trim();
  if (/^[0-9]{6}$/.test(factor)) body.otp = factor;
  else if (factor) body.recovery_code = factor;
  const result = await api('/auth/login', {
    method: 'POST', auth: false,
    body
  });
  const value = {
    token: result.token,
    tenant: result.tenant.code,
    tenantName: result.tenant.name,
    timezone: result.tenant.timezone || 'Europe/Istanbul',
    user: result.user.username,
    name: result.user.name,
    role: result.user.role,
    driverId: result.user.driver_id || null
  };
  setSession(value);
  return value;
}

async function logout() {
  try { await api('/auth/logout', { method: 'POST' }); } catch (_) { /* local sign-out still works */ }
  setSession(null);
  location.replace('/login.html');
}

function esc(value) {
  return String(value ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
}

function tenantToday() {
  const parts = Object.fromEntries(new Intl.DateTimeFormat('en-CA', {
    timeZone: SESSION?.timezone || 'Europe/Istanbul', year: 'numeric', month: '2-digit', day: '2-digit'
  }).formatToParts(new Date()).map(part => [part.type, part.value]));
  return `${parts.year}-${parts.month}-${parts.day}`;
}

function localDateTimeToUtc(date, time) {
  const [year, month, day] = date.split('-').map(Number);
  const [hour, minute] = time.split(':').map(Number);
  const target = Date.UTC(year, month - 1, day, hour, minute);
  let instant = target;
  const formatter = new Intl.DateTimeFormat('en-CA', {
    timeZone: SESSION?.timezone || 'Europe/Istanbul', year: 'numeric', month: '2-digit', day: '2-digit',
    hour: '2-digit', minute: '2-digit', hourCycle: 'h23'
  });
  for (let i = 0; i < 3; i++) {
    const parts = Object.fromEntries(formatter.formatToParts(new Date(instant)).map(part => [part.type, part.value]));
    const represented = Date.UTC(+parts.year, +parts.month - 1, +parts.day, +parts.hour, +parts.minute);
    instant += target - represented;
  }
  return new Date(instant).toISOString();
}

function formatTime(value) {
  if (!value) return '';
  return new Intl.DateTimeFormat('tr-TR', {
    timeZone: SESSION?.timezone || 'Europe/Istanbul', hour: '2-digit', minute: '2-digit', hourCycle: 'h23'
  }).format(new Date(value));
}

function dateInTenantZone(value) {
  if (!value) return tenantToday();
  const parts = Object.fromEntries(new Intl.DateTimeFormat('en-CA', {
    timeZone: SESSION?.timezone || 'Europe/Istanbul', year: 'numeric', month: '2-digit', day: '2-digit'
  }).formatToParts(new Date(value)).map(part => [part.type, part.value]));
  return `${parts.year}-${parts.month}-${parts.day}`;
}

function normalizeJob(job) {
  return {
    id: job.id, code: job.code,
    pt: formatTime(job.pickup_at), dl: formatTime(job.deadline_at),
    pickupAt: job.pickup_at, deadlineAt: job.deadline_at,
    from: job.pickup_address, to: job.dropoff_address,
    fromC: [+job.pickup_lat, +job.pickup_lng], toC: [+job.dropoff_lat, +job.dropoff_lng],
    seriesId: job.series_id, seriesOccurrence: job.series_occurrence, seriesLeg: job.series_leg, seriesFrequency: job.series_frequency,
    driver: job.driver_id, vehicle: job.vehicle_id, status: job.status,
    name: job.customer_name, phone: job.customer_phone || '', pax: job.pax_count,
    customer_notice_channel: job.customer_notice_channel, customer_notice_consent_at: job.customer_notice_consent_at,
    uetds_status: job.uetds_status, uetds_reference: job.uetds_reference, uetds_note: job.uetds_note,
    luggage: job.luggage_count, flight: job.flight_no || '', notes: job.notes || '', price: job.price,
    needsDriverCheck: !!job.needs_driver_check, departureOverdue: !!job.departure_overdue,
    events: (job.events || []).map(event => ({
      s: event.status,
      t: new Intl.DateTimeFormat('tr-TR', { timeZone: SESSION?.timezone || 'Europe/Istanbul', dateStyle: 'short', timeStyle: 'short' }).format(new Date(event.created_at))
    }))
  };
}

function normalizeDriver(driver) {
  return {
    id: driver.id, userId: driver.user_id, username: driver.user?.username || '',
    name: driver.user?.name || '', phone: driver.user?.phone || '',
    vehicle: driver.current_vehicle_id, status: driver.status, isActive: !!driver.user?.is_active,
    notificationsReady: driver.notifications_ready !== false,
    lastLat: driver.last_lat == null ? null : Number(driver.last_lat), lastLng: driver.last_lng == null ? null : Number(driver.last_lng), lastSeenAt: driver.last_seen_at || null
  };
}

function normalizeVehicle(vehicle) {
  return {
    id: vehicle.id, plate: vehicle.plate, brand: vehicle.brand || '',
    model: vehicle.model || '', type: vehicle.type || '', cap: vehicle.capacity,
    isActive: !!vehicle.is_active,
    currentOdometer: vehicle.current_odometer_km,
    averageFuelConsumption: vehicle.average_fuel_consumption,
    averageFuelCostPerKm: vehicle.average_fuel_cost_per_km
  };
}

async function load(date = tenantToday()) {
  let page = 1, jobs = [], lastPage = 1;
  do {
    const result = await api(`/jobs?date=${encodeURIComponent(date)}&per_page=100&page=${page}`);
    jobs = jobs.concat(result.data || []);
    lastPage = result.meta?.last_page || 1;
    page++;
  } while (page <= lastPage);

  const requests = [apiAllPages('/drivers')];
  if (SESSION.role !== 'driver') requests.push(apiAllPages('/vehicles'));
  const [driversResult, vehiclesResult = { data: [] }] = await Promise.all(requests);
  const state = {
    jobs: jobs.map(normalizeJob),
    drivers: (driversResult.data || []).map(normalizeDriver),
    vehicles: (vehiclesResult.data || []).map(normalizeVehicle)
  };
  cacheState(state);
  return state;
}

async function apiAllPages(path, pageSize = 100) {
  let page = 1, rows = [], lastPage = 1;
  do {
    const separator = path.includes('?') ? '&' : '?';
    const result = await api(`${path}${separator}per_page=${pageSize}&page=${page}`);
    rows.push(...(result.data || []));
    lastPage = result.meta?.last_page || 1;
    page++;
  } while (page <= lastPage);
  return { data: rows };
}

async function createJob(form) {
  const body = {
    pickup_address: form.from.trim(), pickup_lat: +form.fromLat, pickup_lng: +form.fromLon,
    dropoff_address: form.to.trim(), dropoff_lat: +form.toLat, dropoff_lng: +form.toLon,
    pickup_at: localDateTimeToUtc(form.pickupDate, form.pt),
    deadline_at: localDateTimeToUtc(form.pickupDate, form.dl),
    customer_name: form.name.trim(), customer_phone: form.phone || null,
    customer_notice_channel: form.noticeChannel || null, customer_notice_consent: !!form.noticeConsent,
    pax_count: +form.pax || 1, luggage_count: +form.luggage || 0,
    request_pending: form.requestPending === '1',
    flight_no: form.flight || null, notes: form.notes || null,
    driver_id: form.driver ? +form.driver : null,
    vehicle_id: form.driver ? (loadCacheDriverVehicle(form.driver) || null) : null,
    ...(SESSION.role === 'company_admin' && form.price !== '' ? { price: Number(form.price) } : {})
  };
  if (SESSION.role === 'company_admin') {
    for (const key of ['account_id','pickup_region_id','dropoff_region_id','vehicle_category_id']) body[key] = form[key] ? Number(form[key]) : null;
    body.auto_price = form.auto_price === '1';
    body.driver_fee = Number(form.driver_fee || 0);
    body.sale_currency=form.sale_currency||'TRY';body.driver_currency=form.driver_currency||'TRY';body.exchange_rate=Number(form.exchange_rate||1);if(form.sale_amount!==' '&&form.sale_amount!==''&&form.sale_amount!=null)body.sale_amount=Number(form.sale_amount);
  }
  if (form.returnTrip) {
    body.return_trip = true;
    body.return_pickup_at = localDateTimeToUtc(form.returnDate, form.returnPickupTime);
    body.return_deadline_at = localDateTimeToUtc(form.returnDate, form.returnDeadlineTime);
  }
  if (form.repeatFrequency !== 'none') {
    body.repeat_frequency = form.repeatFrequency;
    body.repeat_count = Number(form.repeatCount);
  }
  return api('/jobs', { method: 'POST', body });
}

async function updateJob(jobId, form) {
  return api(`/jobs/${jobId}`, { method: 'PUT', body: {
    pickup_address: form.from.trim(), pickup_lat: +form.fromLat, pickup_lng: +form.fromLon,
    dropoff_address: form.to.trim(), dropoff_lat: +form.toLat, dropoff_lng: +form.toLon,
    pickup_at: localDateTimeToUtc(form.pickupDate, form.pt),
    deadline_at: localDateTimeToUtc(form.deadlineDate, form.dl),
    customer_name: form.name.trim(), customer_phone: form.phone || null,
    customer_notice_channel: form.noticeChannel || null, customer_notice_consent: !!form.noticeConsent,
    pax_count: +form.pax || 1, luggage_count: +form.luggage || 0,
    flight_no: form.flight || null, notes: form.notes || null
  } });
}

let lastLoadedState = null;
function cacheState(state) { lastLoadedState = state; }
function loadCacheDriverVehicle(driverId) {
  return lastLoadedState?.drivers.find(driver => driver.id === +driverId)?.vehicle || null;
}

async function assignJob(jobId, driverId) {
  const vehicleId = driverId ? loadCacheDriverVehicle(driverId) : null;
  return api(`/jobs/${jobId}/assign`, { method: 'POST', body: { driver_id: driverId || null, vehicle_id: vehicleId } });
}

async function updateJobStatus(jobId, status, lat = null, lng = null) {
  return api(`/jobs/${jobId}/status`, { method: 'POST', body: { status, lat, lng } });
}

async function saveDriver(driver, isNew) {
  const body = {
    username: driver.username, name: driver.name, phone: driver.phone || null,
    vehicle_id: driver.vehicle ? +driver.vehicle : null,
    ...(!isNew && driver.isActive !== undefined ? { is_active: !!driver.isActive } : {}),
    ...(driver.password ? { password: driver.password } : {})
  };
  return isNew
    ? api('/drivers', { method: 'POST', body })
    : api(`/drivers/${driver.id}`, { method: 'PUT', body });
}

async function removeDriver(id) { return api(`/drivers/${id}`, { method: 'DELETE' }); }

async function saveVehicle(vehicle, isNew) {
  const body = {
    plate: vehicle.plate, brand: vehicle.brand || null, model: vehicle.model,
    capacity: +vehicle.cap, type: vehicle.type || null,
    ...(!isNew && vehicle.isActive !== undefined ? { is_active: !!vehicle.isActive } : {})
  };
  return isNew
    ? api('/vehicles', { method: 'POST', body })
    : api(`/vehicles/${vehicle.id}`, { method: 'PUT', body });
}

async function removeVehicle(id) { return api(`/vehicles/${id}`, { method: 'DELETE' }); }

function now() {
  return new Intl.DateTimeFormat('tr-TR', { timeZone: SESSION?.timezone || 'Europe/Istanbul', hour: '2-digit', minute: '2-digit' }).format(new Date());
}

function navLinks(place, coords) {
  const c = coords;
  if (!c || !Number.isFinite(c[0]) || !Number.isFinite(c[1])) return '<span class="warn">Koordinat yok, harita bağlantısı üretilemedi</span>';
  const [lat, lon] = c;
  return '<div class="links">' +
    `<a target="_blank" rel="noopener" href="https://www.google.com/maps/dir/?api=1&destination=${lat},${lon}">Google Maps</a>` +
    `<a target="_blank" rel="noopener" href="https://maps.apple.com/?daddr=${lat},${lon}">Apple Maps</a>` +
    `<a target="_blank" rel="noopener" href="https://yandex.com.tr/maps/?rtext=~${lat},${lon}&rtt=auto">Yandex</a>` +
    `<a target="_blank" rel="noopener" href="https://waze.com/ul?ll=${lat},${lon}&navigate=yes">Waze</a></div>`;
}

function badge(status) {
  const [label, className] = STATUS[status] || ['Bilinmeyen durum', 's-new'];
  return `<span class="pill ${className}">${esc(label)}</span>`;
}

function toast(message) {
  const element = document.createElement('div');
  element.className = 'toast';
  element.setAttribute('role', 'status');
  element.textContent = message;
  document.body.appendChild(element);
  setTimeout(() => element.remove(), 3000);
}
