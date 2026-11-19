import React, { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import {
  ActivityIndicator,
  Alert,
  Linking,
  Modal,
  Pressable,
  Platform,
  RefreshControl,
  SafeAreaView,
  ScrollView,
  StatusBar,
  StyleSheet,
  Text,
  TextInput,
  View,
} from 'react-native';
import * as SecureStore from 'expo-secure-store';
import * as Notifications from 'expo-notifications';
import * as Location from 'expo-location';
import Constants from 'expo-constants';

declare const __DEV__: boolean;

const API_BASE = (process.env.EXPO_PUBLIC_API_BASE || '').replace(/\/$/, '');
const SESSION_KEY = 'artius_mobile_session_v1';
const COLORS = { ink: '#10243A', muted: '#6D7B89', blue: '#1769AA', pale: '#F3F7FA', line: '#E0E7ED', white: '#FFFFFF', green: '#18835B', red: '#B73B3B' };

type User = { id: number; name: string; username: string; role: 'driver' | 'operator' | 'company_admin'; driver_id?: number | null };
type Session = { token: string; user: User; tenant: { code: string; name: string; timezone: string } };
type Job = {
  id: number; code: string; status: string; pickup_at: string; deadline_at: string;
  pickup_address: string; dropoff_address: string; customer_name: string;
  customer_phone?: string | null; pax_count: number; price?: number | string | null; flight_no?: string | null; luggage_count?: number | null; notes?: string | null;
  needs_driver_check?: boolean; departure_overdue?: boolean;
  driver_id?: number | null; driver?: { user?: { name?: string } } | null;
  series_id?: string | null; series_occurrence?: number | null; series_leg?: 'single' | 'outbound' | 'return'; series_frequency?: 'none' | 'daily' | 'weekly';
  pickup_lat?: number | null; pickup_lng?: number | null; dropoff_lat?: number | null; dropoff_lng?: number | null;
};
type Driver = { id: number; current_vehicle_id?: number | null; notifications_ready?: boolean; user?: { name?: string; username?: string; phone?: string | null; is_active?: boolean }; vehicle?: { plate?: string } | null };
type Vehicle = { id: number; plate: string; brand?: string | null; model: string; type?: string | null; capacity: number; is_active: boolean };
type Report = { total_jobs: number; active_jobs: number; waiting_jobs: number; completed_jobs: number; cancelled_jobs: number; no_show_jobs: number; revenue_completed: number; priced_completed_jobs: number; start_date?: string; end_date?: string };
type Tab = 'jobs' | 'drivers' | 'vehicles' | 'reports' | 'finance';
type ReportPeriod = 'daily' | 'weekly' | 'monthly' | 'yearly';
type FinanceJob = { id: number; code: string; status: string; customer_name: string; price: number | string | null; paid_amount: number | string; payment_method?: string | null; payment_note?: string | null };
type FinanceSummary = { revenue: number; received: number; outstanding: number; fuel_cost: number; other_expenses: number; vehicle_expenses_total: number; jobs: FinanceJob[] };
type Address = { label: string; lat: number; lng: number };
type PlaceSuggestion = { id?: string; label: string; name?: string; lat?: number; lng?: number; saved?: boolean };
class ApiError extends Error { constructor(message: string, public status: number) { super(message); } }

const STATUS: Record<string, string> = {
  created: 'Şoför bekliyor', assigned: 'Atandı', accepted: 'Kabul edildi', rejected: 'Reddedildi',
  on_the_way: 'Yolda', arrived: 'Varışta', picked_up: 'Yolcu alındı', completed: 'Tamamlandı',
  cancelled: 'İptal edildi', no_show: 'Yolcu bulunamadı',
};
const NEXT: Record<string, { value: string; label: string }[]> = {
  assigned: [{ value: 'rejected', label: 'Reddet' }, { value: 'accepted', label: 'Kabul et' }],
  accepted: [{ value: 'on_the_way', label: 'Yola çıktım' }],
  on_the_way: [{ value: 'arrived', label: 'Varış noktasına geldim' }],
  arrived: [{ value: 'picked_up', label: 'Yolcuyu aldım' }, { value: 'no_show', label: 'Yolcu gelmedi' }],
  picked_up: [{ value: 'completed', label: 'Transferi tamamla' }],
};

function apiUrl(): string {
  if (!API_BASE) throw new Error('API adresi ayarlanmamış. EXPO_PUBLIC_API_BASE değerini yapılandırın.');
  if (!__DEV__ && !API_BASE.startsWith('https://')) throw new Error('Yayın sürümü yalnızca HTTPS API adresiyle çalışır.');
  return API_BASE;
}

function shiftPeriodDate(date: string, period: ReportPeriod, direction: number): string {
  const value = new Date(`${date}T12:00:00Z`);
  if (period === 'daily') value.setUTCDate(value.getUTCDate() + direction);
  else if (period === 'weekly') value.setUTCDate(value.getUTCDate() + 7 * direction);
  else if (period === 'monthly') value.setUTCMonth(value.getUTCMonth() + direction);
  else value.setUTCFullYear(value.getUTCFullYear() + direction);
  return value.toISOString().slice(0, 10);
}

async function request(path: string, token?: string, method = 'GET', body?: unknown) {
  const headers: Record<string, string> = { Accept: 'application/json' };
  if (token) headers.Authorization = `Bearer ${token}`;
  if (body !== undefined) headers['Content-Type'] = 'application/json';
  let response: Response;
  try {
    response = await fetch(`${apiUrl()}${path}`, { method, headers, body: body === undefined ? undefined : JSON.stringify(body) });
  } catch {
    throw new Error('Sunucuya bağlanılamadı. İnternet bağlantısını ve API adresini kontrol edin.');
  }
  const raw = await response.text();
  let data: any = {};
  try { data = raw ? JSON.parse(raw) : {}; } catch { data = {}; }
  if (!response.ok) {
    const validation = data.errors && Object.values(data.errors).flat()[0];
    throw new ApiError(String(validation || data.message || `İstek başarısız (${response.status}).`), response.status);
  }
  return data;
}

async function requestAllPages(path: string, token: string, perPage = 100) {
  let page = 1, rows: any[] = [], lastPage = 1;
  do {
    const result = await request(`${path}${path.includes('?') ? '&' : '?'}per_page=${perPage}&page=${page}`, token);
    rows = rows.concat(result.data || []);
    lastPage = result.meta?.last_page || 1;
    page++;
  } while (page <= lastPage);
  return rows;
}

function time(value: string, timezone = 'Europe/Istanbul') {
  return new Intl.DateTimeFormat('tr-TR', { timeZone: timezone, hour: '2-digit', minute: '2-digit', hourCycle: 'h23' }).format(new Date(value));
}

function dateInZone(timezone: string) {
  const parts = Object.fromEntries(new Intl.DateTimeFormat('en-CA', { timeZone: timezone, year: 'numeric', month: '2-digit', day: '2-digit' }).formatToParts(new Date()).map(part => [part.type, part.value]));
  return `${parts.year}-${parts.month}-${parts.day}`;
}

function datePartInZone(value: string, timezone: string) {
  const parts = Object.fromEntries(new Intl.DateTimeFormat('en-CA', { timeZone: timezone, year: 'numeric', month: '2-digit', day: '2-digit' }).formatToParts(new Date(value)).map(part => [part.type, part.value]));
  return `${parts.year}-${parts.month}-${parts.day}`;
}

function shiftDate(value: string, amount: number) {
  const [year, month, day] = value.split('-').map(Number);
  const date = new Date(Date.UTC(year, month - 1, day + amount));
  return `${date.getUTCFullYear()}-${String(date.getUTCMonth() + 1).padStart(2, '0')}-${String(date.getUTCDate()).padStart(2, '0')}`;
}

function displayDate(value: string, timezone: string) {
  const [year, month, day] = value.split('-').map(Number);
  return new Intl.DateTimeFormat('tr-TR', { timeZone: timezone, weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' }).format(new Date(Date.UTC(year, month - 1, day, 12)));
}

function money(value: number | string | null | undefined) {
  return new Intl.NumberFormat('tr-TR', { style: 'currency', currency: 'TRY' }).format(Number(value) || 0);
}

function localDateTimeToUtc(date: string, time: string, timezone: string) {
  const [year, month, day] = date.split('-').map(Number);
  const [hour, minute] = time.split(':').map(Number);
  const target = Date.UTC(year, month - 1, day, hour, minute);
  let instant = target;
  const formatter = new Intl.DateTimeFormat('en-CA', { timeZone: timezone, year: 'numeric', month: '2-digit', day: '2-digit', hour: '2-digit', minute: '2-digit', hourCycle: 'h23' });
  for (let i = 0; i < 3; i++) {
    const parts = Object.fromEntries(formatter.formatToParts(new Date(instant)).map(part => [part.type, part.value]));
    const represented = Date.UTC(Number(parts.year), Number(parts.month) - 1, Number(parts.day), Number(parts.hour), Number(parts.minute));
    instant += target - represented;
  }
  return new Date(instant).toISOString();
}

function newPlacesSession() {
  return `places_${Date.now()}_${Math.random().toString(36).slice(2, 15)}`;
}

function Button({ label, onPress, secondary = false, disabled = false }: { label: string; onPress: () => void; secondary?: boolean; disabled?: boolean }) {
  return <Pressable accessibilityRole="button" disabled={disabled} onPress={onPress} style={({ pressed }) => [styles.button, secondary && styles.buttonSecondary, pressed && styles.pressed, disabled && styles.disabled]}>
    <Text style={[styles.buttonText, secondary && styles.buttonTextSecondary]}>{label}</Text>
  </Pressable>;
}

function AddressPicker({ title, authToken, savedPlaces, onSelect, initial = null }: { title: string; authToken: string; savedPlaces: PlaceSuggestion[]; onSelect: (address: Address | null) => void; initial?: Address | null }) {
  const [query, setQuery] = useState(initial?.label || '');
  const [selected, setSelected] = useState<PlaceSuggestion | null>(initial ? { ...initial } : null);
  const [suggestions, setSuggestions] = useState<PlaceSuggestion[]>([]);
  const [hint, setHint] = useState('');
  const [loading, setLoading] = useState(false);
  const sessionRef = useRef('');
  const sequence = useRef(0);

  useEffect(() => {
    const id = ++sequence.current;
    const q = query.trim();
    if (!q || q.length < 3 || (selected && q === selected.label)) {
      setSuggestions([]); setHint(''); return;
    }
    const saved = savedPlaces.filter(place => `${place.label} ${place.name || ''}`.toLocaleLowerCase('tr').includes(q.toLocaleLowerCase('tr')));
    if (saved.some(place => place.label.toLocaleLowerCase('tr') === q.toLocaleLowerCase('tr'))) {
      setSuggestions(saved); setHint(''); return;
    }
    const timer = setTimeout(async () => {
      setSuggestions(saved);
      setHint('');
      if (!sessionRef.current) sessionRef.current = newPlacesSession();
      setLoading(true);
      try {
        const params = `q=${encodeURIComponent(q)}&session_token=${encodeURIComponent(sessionRef.current)}`;
        const result = await request(`/places/autocomplete?${params}`, authToken);
        if (id === sequence.current) setSuggestions([...saved, ...(result.data || [])].slice(0, 7));
      } catch (e) {
        if (id === sequence.current) setHint(saved.length ? 'Diğer adresleri aramak için Places API anahtarı gerekir.' : (e instanceof Error ? e.message : 'Adres aranamadı.'));
      } finally { if (id === sequence.current) setLoading(false); }
    }, 350);
    return () => clearTimeout(timer);
  }, [query, selected, authToken, savedPlaces]);

  const choose = async (place: PlaceSuggestion) => {
    sequence.current++;
    setSuggestions([]); setHint('');
    if (place.lat != null && place.lng != null) {
      setSelected(place); setQuery(place.label); sessionRef.current = '';
      onSelect({ label: place.label, lat: place.lat, lng: place.lng });
      return;
    }
    if (!place.id) return;
    setLoading(true);
    const sessionToken = sessionRef.current || newPlacesSession();
    try {
      const result = await request(`/places/details/${encodeURIComponent(place.id)}?session_token=${encodeURIComponent(sessionToken)}`, authToken);
      const address: Address = { label: result.data.label || place.label, lat: Number(result.data.lat), lng: Number(result.data.lng) };
      setSelected({ ...place, ...address }); setQuery(address.label); sessionRef.current = '';
      onSelect(address);
    } catch (e) { setHint(e instanceof Error ? e.message : 'Adres koordinatı alınamadı.'); }
    finally { setLoading(false); }
  };

  return <View style={styles.addressField}>
    <Text style={styles.formLabel}>{title}</Text>
    <TextInput accessibilityLabel={title} placeholder="Otel, havalimanı veya açık adres" value={query} onChangeText={value => { setQuery(value); setSelected(null); onSelect(null); }} style={[styles.input, selected && styles.inputSelected]} />
    {selected ? <Text style={styles.addressSelected}>✓ Harita koordinatı seçildi</Text> : <Text style={styles.addressHint}>Koordinatı eklemek için arama sonucuna dokunun.</Text>}
    {loading ? <ActivityIndicator style={styles.addressLoading} size="small" color={COLORS.blue} /> : null}
    {suggestions.length ? <View style={styles.suggestions}>{suggestions.map((place, index) => <Pressable key={place.id || place.label} onPress={() => choose(place)} style={[styles.suggestion, index === 0 && styles.suggestionFirst]}>
      <Text style={styles.suggestionLabel}>{place.name ? `${place.name} · ${place.label}` : place.label}</Text><Text style={styles.suggestionMeta}>{place.saved ? 'Firma kayıtlı noktası' : 'Adres arama sonucu'}</Text>
    </Pressable>)}</View> : null}
    {hint ? <Text style={styles.addressError}>{hint}</Text> : null}
  </View>;
}

export default function App() {
  const [session, setSession] = useState<Session | null>(null);
  const [loadingSession, setLoadingSession] = useState(true);
  const [username, setUsername] = useState('');
  const [password, setPassword] = useState('');
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');
  const [jobs, setJobs] = useState<Job[]>([]);
  const [savedPlaces, setSavedPlaces] = useState<PlaceSuggestion[]>([]);
  const [drivers, setDrivers] = useState<Driver[]>([]);
  const [vehicles, setVehicles] = useState<Vehicle[]>([]);
  const [report, setReport] = useState<Report | null>(null);
  const [reportPeriod, setReportPeriod] = useState<ReportPeriod>('daily');
  const [finance, setFinance] = useState<FinanceSummary | null>(null);
  const [editingFinanceJob, setEditingFinanceJob] = useState<FinanceJob | null>(null);
  const [financePaidAmount, setFinancePaidAmount] = useState('');
  const [financePaymentMethod, setFinancePaymentMethod] = useState('');
  const [financePaymentNote, setFinancePaymentNote] = useState('');
  const [financeBusy, setFinanceBusy] = useState(false);
  const [activeTab, setActiveTab] = useState<Tab>('jobs');
  const [managementOpen, setManagementOpen] = useState(false);
  const [managementKind, setManagementKind] = useState<'driver' | 'vehicle'>('driver');
  const [editingDriver, setEditingDriver] = useState<Driver | null>(null);
  const [editingVehicle, setEditingVehicle] = useState<Vehicle | null>(null);
  const [managerName, setManagerName] = useState('');
  const [managerUsername, setManagerUsername] = useState('');
  const [managerPhone, setManagerPhone] = useState('');
  const [managerPassword, setManagerPassword] = useState('');
  const [managerVehicleId, setManagerVehicleId] = useState<number | null>(null);
  const [vehiclePlate, setVehiclePlate] = useState('');
  const [vehicleBrand, setVehicleBrand] = useState('');
  const [vehicleModel, setVehicleModel] = useState('');
  const [vehicleType, setVehicleType] = useState('');
  const [vehicleCapacity, setVehicleCapacity] = useState('4');
  const [managementBusy, setManagementBusy] = useState(false);
  const [assigningJob, setAssigningJob] = useState<Job | null>(null);
  const [editingJob, setEditingJob] = useState<Job | null>(null);
  const [selectedDate, setSelectedDate] = useState('');
  const [refreshing, setRefreshing] = useState(false);
  const [pushToken, setPushToken] = useState('');
  const [pushBusy, setPushBusy] = useState(false);
  const [pushReady, setPushReady] = useState(false);
  const [pushSetupMessage, setPushSetupMessage] = useState('');
  const [pushCanOpenSettings, setPushCanOpenSettings] = useState(false);
  const pushSetupStartedFor = useRef<string | null>(null);
  const lastLocationSentAt = useRef(0);
  const [newJobOpen, setNewJobOpen] = useState(false);
  const [createBusy, setCreateBusy] = useState(false);
  const [createError, setCreateError] = useState('');
  const [newJobDate, setNewJobDate] = useState('');
  const [pickup, setPickup] = useState<Address | null>(null);
  const [dropoff, setDropoff] = useState<Address | null>(null);
  const [customerName, setCustomerName] = useState('');
  const [customerPhone, setCustomerPhone] = useState('');
  const [passengerCount, setPassengerCount] = useState('2');
  const [luggageCount, setLuggageCount] = useState('0');
  const [flightNumber, setFlightNumber] = useState('');
  const [jobNotes, setJobNotes] = useState('');
  const [jobPrice, setJobPrice] = useState('');
  const [pickupTime, setPickupTime] = useState('14:30');
  const [deadlineTime, setDeadlineTime] = useState('15:45');
  const [newJobDriver, setNewJobDriver] = useState<number | null>(null);
  const [returnTrip, setReturnTrip] = useState(false);
  const [returnDate, setReturnDate] = useState('');
  const [returnPickupTime, setReturnPickupTime] = useState('18:00');
  const [returnDeadlineTime, setReturnDeadlineTime] = useState('19:00');
  const [repeatFrequency, setRepeatFrequency] = useState<'none' | 'daily' | 'weekly'>('none');
  const [repeatCount, setRepeatCount] = useState('2');

  const signOut = useCallback(async (remote = true) => {
    const old = session;
    setSession(null);
    setJobs([]);
    setSavedPlaces([]);
    await SecureStore.deleteItemAsync(SESSION_KEY);
    if (remote && old?.token) {
      const requests = [request('/auth/logout', old.token, 'POST').catch(() => undefined)];
      if (pushToken) requests.push(request('/device-tokens', old.token, 'DELETE', { token: pushToken }).catch(() => undefined));
      await Promise.all(requests);
    }
    setPushToken('');
    setPushReady(false);
  }, [session, pushToken]);

  const refresh = useCallback(async (current = session, dateOverride?: string) => {
    if (!current) return;
    try {
      const date = dateOverride || selectedDate || dateInZone(current.tenant.timezone || 'Europe/Istanbul');
      const isStaff = current.user.role !== 'driver';
      const jobsRequest = requestAllPages(`/jobs?date=${encodeURIComponent(date)}`, current.token);
      const driversRequest = isStaff ? requestAllPages('/drivers', current.token) : Promise.resolve([]);
      const vehiclesRequest = isStaff ? requestAllPages('/vehicles', current.token) : Promise.resolve([]);
      const placesRequest = isStaff ? request('/places', current.token).then(result => result.data || []) : Promise.resolve([]);
      const [jobResult, driverResult, vehicleResult, placesResult] = await Promise.all([jobsRequest, driversRequest, vehiclesRequest, placesRequest]);
      setJobs(jobResult);
      setDrivers(driverResult);
      setVehicles(vehicleResult);
      setSavedPlaces(placesResult.map((place: any) => ({ label: place.address || place.name, name: place.name, lat: Number(place.lat), lng: Number(place.lng), saved: true })));
      setError('');
    } catch (e) {
      const message = e instanceof Error ? e.message : 'İşler alınamadı.';
      if (e instanceof ApiError && e.status === 401) await signOut(false);
      else setError(message);
    }
  }, [session, selectedDate, signOut]);

  useEffect(() => {
    let mounted = true;
    (async () => {
      try {
        const raw = await SecureStore.getItemAsync(SESSION_KEY);
        if (!raw) return;
        const saved = JSON.parse(raw) as Session;
        const current = await request('/me', saved.token);
        const valid = { ...saved, user: current.user, tenant: current.tenant };
        if (mounted) { setSession(valid); setSelectedDate(dateInZone(valid.tenant.timezone || 'Europe/Istanbul')); }
      } catch {
        await SecureStore.deleteItemAsync(SESSION_KEY);
      } finally {
        if (mounted) setLoadingSession(false);
      }
    })();
    return () => { mounted = false; };
  }, []);

  useEffect(() => { if (session && selectedDate && (session.user.role !== 'driver' || pushReady)) refresh(session); }, [session, selectedDate, pushReady, refresh]);
  const hasActiveDriverJob = session?.user.role === 'driver' && jobs.some(job => ['assigned', 'accepted', 'on_the_way', 'arrived', 'picked_up'].includes(job.status));
  useEffect(() => {
    if (!session || session.user.role !== 'driver' || !pushReady || !hasActiveDriverJob) return;
    let active = true;
    let subscription: Location.LocationSubscription | null = null;
    (async () => {
      const permission = await Location.requestForegroundPermissionsAsync();
      if (permission.status !== 'granted' || !active) return;
      subscription = await Location.watchPositionAsync({ accuracy: Location.Accuracy.Balanced, timeInterval: 30_000, distanceInterval: 100 }, location => {
        const now = Date.now();
        if (now - lastLocationSentAt.current < 25_000) return;
        lastLocationSentAt.current = now;
        request('/driver/location', session.token, 'POST', { lat: location.coords.latitude, lng: location.coords.longitude }).catch(() => undefined);
      });
    })().catch(() => undefined);
    return () => { active = false; subscription?.remove(); };
  }, [session, pushReady, hasActiveDriverJob]);
  useEffect(() => {
    if (!session || (session.user.role === 'driver' && !pushReady)) return;
    const timer = setInterval(() => refresh(session), 30_000);
    return () => clearInterval(timer);
  }, [session, selectedDate, pushReady, refresh]);
  useEffect(() => {
    if (!session || session.user.role !== 'company_admin' || activeTab !== 'reports' || !selectedDate) return;
    let current = true;
    setReport(null);
    request(reportPeriod === 'daily' ? `/reports/daily?date=${encodeURIComponent(selectedDate)}` : `/reports/period?period=${reportPeriod}&date=${encodeURIComponent(selectedDate)}`, session.token)
      .then(result => { if (current) setReport(result.data); })
      .catch(e => { if (current) setError(e instanceof Error ? e.message : 'Rapor alınamadı.'); });
    return () => { current = false; };
  }, [session, selectedDate, activeTab, reportPeriod]);

  useEffect(() => {
    if (!session || session.user.role !== 'company_admin' || activeTab !== 'finance' || !selectedDate) return;
    let current = true;
    setFinance(null);
    (async () => {
      const first = await request(`/finance/jobs?date=${encodeURIComponent(selectedDate)}&per_page=100&page=1`, session.token);
      const result = first.data;
      let allJobs = result.jobs || [];
      for (let page = 2; page <= (result.jobs_meta?.last_page || 1); page++) {
        const next = await request(`/finance/jobs?date=${encodeURIComponent(selectedDate)}&per_page=100&page=${page}`, session.token);
        allJobs = allJobs.concat(next.data?.jobs || []);
      }
      result.jobs = allJobs;
      if (current) setFinance(result);
    })()
      .catch(e => { if (current) setError(e instanceof Error ? e.message : 'Finans kayıtları alınamadı.'); });
    return () => { current = false; };
  }, [session, selectedDate, activeTab]);

  useEffect(() => {
    const subscription = Notifications.addNotificationResponseReceivedListener(response => {
      const data = response.notification.request.content.data as { pickupAt?: unknown; type?: unknown };
      if (session && typeof data?.pickupAt === 'string') {
        setSelectedDate(datePartInZone(data.pickupAt, session.tenant.timezone || 'Europe/Istanbul'));
        if (data.type === 'job_assigned' || data.type === 'driver_reminder' || data.type === 'job_status_changed') setActiveTab('jobs');
      }
    });
    return () => subscription.remove();
  }, [session]);

  const enablePushNotifications = async () => {
    if (!session || pushBusy) return;
    const projectId = process.env.EXPO_PUBLIC_EAS_PROJECT_ID || Constants.expoConfig?.extra?.eas?.projectId || Constants.easConfig?.projectId;
    if (!projectId) {
      setPushReady(false);
      setPushSetupMessage('Bu uygulama henüz Expo EAS projesine bağlanmamış. Yönetici EAS projectId ekleyip yeni telefon uygulaması derlemesi oluşturmalı.');
      return;
    }
    if (Platform.OS !== 'ios' && Platform.OS !== 'android') return;
    setPushBusy(true);
    setPushSetupMessage('');
    try {
      if (Platform.OS === 'android') {
        await Notifications.setNotificationChannelAsync('default', { name: 'Transfer atamaları', importance: Notifications.AndroidImportance.HIGH, sound: 'default' });
      }
      let permission = await Notifications.getPermissionsAsync();
      if (permission.status !== 'granted') permission = await Notifications.requestPermissionsAsync();
      if (permission.status !== 'granted') {
        setPushCanOpenSettings(!permission.canAskAgain);
        throw new Error(session.user.role === 'driver' ? 'İş atamalarını alabilmek için bildirim izni gerekli.' : 'Durum bildirimleri için bildirim izni gerekli.');
      }
      const token = (await Notifications.getExpoPushTokenAsync({ projectId })).data;
      await request('/device-tokens', session.token, 'POST', { token, platform: Platform.OS });
      setPushToken(token); setPushReady(true); setPushCanOpenSettings(false);
    } catch (e) { setPushReady(false); setPushSetupMessage(e instanceof Error ? e.message : 'Bildirimler kurulamadı.'); }
    finally { setPushBusy(false); }
  };

  useEffect(() => {
    if (!session) { setPushReady(false); pushSetupStartedFor.current = null; return; }
    if (session.user.role !== 'driver') { setPushReady(true); return; }
    if (pushSetupStartedFor.current === session.token) return;
    pushSetupStartedFor.current = session.token;
    void enablePushNotifications();
  }, [session?.token]);

  const login = async () => {
    setBusy(true); setError('');
    try {
      const result = await request('/auth/login', undefined, 'POST', { username: username.trim().toLowerCase(), password, client: 'mobile' });
      const value: Session = { token: result.token, user: result.user, tenant: result.tenant };
      await SecureStore.setItemAsync(SESSION_KEY, JSON.stringify(value));
      setPassword(''); setSelectedDate(dateInZone(value.tenant.timezone || 'Europe/Istanbul')); setSession(value);
    } catch (e) { setError(e instanceof Error ? e.message : 'Giriş başarısız.'); }
    finally { setBusy(false); }
  };

  const changeStatus = async (job: Job, next: string) => {
    setBusy(true);
    try {
      await request(`/jobs/${job.id}/status`, session?.token, 'POST', { status: next });
      await refresh(session);
    } catch (e) { Alert.alert('Durum güncellenemedi', e instanceof Error ? e.message : 'Tekrar deneyin.'); }
    finally { setBusy(false); }
  };

  const assignDriver = async (job: Job, driverId: number | null) => {
    setBusy(true);
    try {
      await request(`/jobs/${job.id}/assign`, session?.token, 'POST', { driver_id: driverId });
      setAssigningJob(null);
      await refresh(session);
    } catch (e) { Alert.alert('Atama yapılamadı', e instanceof Error ? e.message : 'Tekrar deneyin.'); }
    finally { setBusy(false); }
  };

  const remindDriver = async (job: Job) => {
    if (!session) return;
    try {
      const result = await request(`/jobs/${job.id}/remind-driver`, session.token, 'POST', {});
      Alert.alert('Hatırlatma gönderildi', result.message || 'Şoföre bildirim iletildi.');
    } catch (e) { Alert.alert('Hatırlatma gönderilemedi', e instanceof Error ? e.message : 'Tekrar deneyin.'); }
  };

  const confirmCancel = (job: Job) => Alert.alert('İşi iptal et', `${job.code} numaralı iş iptal edilsin mi?`, [
    { text: 'Vazgeç', style: 'cancel' },
    { text: 'İptal et', style: 'destructive', onPress: () => changeStatus(job, 'cancelled') },
  ]);

  const openMap = async (address: string, lat?: number | null, lng?: number | null) => {
    const destination = lat != null && lng != null ? `${lat},${lng}` : address;
    const url = `https://www.google.com/maps/dir/?api=1&destination=${encodeURIComponent(destination)}`;
    try { await Linking.openURL(url); }
    catch { Alert.alert('Harita açılamadı', 'Cihazınızda bir harita uygulaması olduğundan emin olun.'); }
  };

  const openNewJob = () => {
    setEditingJob(null);
    setNewJobDate(selectedDate || dateInZone(session?.tenant.timezone || 'Europe/Istanbul'));
    setPickup(null); setDropoff(null); setCustomerName(''); setCustomerPhone('');
    setPassengerCount('2'); setLuggageCount('0'); setFlightNumber(''); setJobNotes('');
    setPickupTime('14:30'); setDeadlineTime('15:45'); setNewJobDriver(null); setCreateError('');
    setReturnTrip(false); setReturnDate(selectedDate || dateInZone(session?.tenant.timezone || 'Europe/Istanbul'));
    setReturnPickupTime('18:00'); setReturnDeadlineTime('19:00'); setRepeatFrequency('none'); setRepeatCount('2');
    setJobPrice('');
    setNewJobOpen(true);
  };

  const openEditJob = (job: Job) => {
    const timezone = session?.tenant.timezone || 'Europe/Istanbul';
    setEditingJob(job);
    setNewJobDate(datePartInZone(job.pickup_at, timezone));
    setPickup({ label: job.pickup_address, lat: Number(job.pickup_lat), lng: Number(job.pickup_lng) });
    setDropoff({ label: job.dropoff_address, lat: Number(job.dropoff_lat), lng: Number(job.dropoff_lng) });
    setCustomerName(job.customer_name); setCustomerPhone(job.customer_phone || '');
    setPassengerCount(String(job.pax_count)); setLuggageCount(String(job.luggage_count ?? 0));
    setFlightNumber(job.flight_no || ''); setJobNotes(job.notes || '');
    setPickupTime(time(job.pickup_at, timezone)); setDeadlineTime(time(job.deadline_at, timezone));
    setReturnTrip(false); setRepeatFrequency('none');
    setNewJobDriver(null); setCreateError(''); setNewJobOpen(true);
  };

  const createJob = async () => {
    const pax = Number(passengerCount);
    const luggage = Number(luggageCount);
    if (!pickup || !dropoff) return setCreateError('Alış ve bırakış adreslerini arama sonuçlarından seçin.');
    if (!customerName.trim()) return setCreateError('Müşteri adı gerekli.');
    if (!/^([01]\d|2[0-3]):[0-5]\d$/.test(pickupTime) || !/^([01]\d|2[0-3]):[0-5]\d$/.test(deadlineTime)) return setCreateError('Saatleri SS:DD biçiminde girin.');
    if (!Number.isInteger(pax) || pax < 1 || pax > 60) return setCreateError('Yolcu sayısı 1 ile 60 arasında olmalı.');
    if (!Number.isInteger(luggage) || luggage < 0 || luggage > 60) return setCreateError('Bagaj sayısı 0 ile 60 arasında olmalı.');
    if (repeatFrequency !== 'none' && (!Number.isInteger(Number(repeatCount)) || Number(repeatCount) < 2 || Number(repeatCount) > 30)) return setCreateError('Tekrar sayısı 2 ile 30 arasında olmalı.');

    const timezone = session?.tenant.timezone || 'Europe/Istanbul';
    const pickupAt = localDateTimeToUtc(newJobDate, pickupTime, timezone);
    const deadlineAt = localDateTimeToUtc(newJobDate, deadlineTime, timezone);
    if (Date.parse(deadlineAt) <= Date.parse(pickupAt)) return setCreateError('En geç bırakış saati, alış saatinden sonra olmalı.');
    let returnPickupAt = '', returnDeadlineAt = '';
    if (returnTrip) {
      if (!returnDate || !/^([01]\d|2[0-3]):[0-5]\d$/.test(returnPickupTime) || !/^([01]\d|2[0-3]):[0-5]\d$/.test(returnDeadlineTime)) return setCreateError('Dönüş tarihi ve saatlerini kontrol edin.');
      returnPickupAt = localDateTimeToUtc(returnDate, returnPickupTime, timezone);
      returnDeadlineAt = localDateTimeToUtc(returnDate, returnDeadlineTime, timezone);
      if (Date.parse(returnPickupAt) <= Date.parse(deadlineAt) || Date.parse(returnDeadlineAt) <= Date.parse(returnPickupAt)) return setCreateError('Dönüş alış zamanı gidişten sonra, bırakış zamanı da alıştan sonra olmalı.');
    }
    if (Date.parse(pickupAt) < Date.now() && (!editingJob || Date.parse(pickupAt) !== Date.parse(editingJob.pickup_at))) return setCreateError('Alış tarihi ve saati geçmiş olamaz.');

    setCreateBusy(true); setCreateError('');
    try {
      const payload: Record<string, unknown> = {
        pickup_address: pickup.label, pickup_lat: pickup.lat, pickup_lng: pickup.lng,
        dropoff_address: dropoff.label, dropoff_lat: dropoff.lat, dropoff_lng: dropoff.lng,
        pickup_at: pickupAt, deadline_at: deadlineAt,
        customer_name: customerName.trim(), customer_phone: customerPhone.trim() || null,
        pax_count: pax, luggage_count: luggage, flight_no: flightNumber.trim() || null,
        notes: jobNotes.trim() || null,
      };
      if (!editingJob && session?.user.role === 'company_admin' && jobPrice.trim() !== '') payload.price = Number(jobPrice.replace(',', '.'));
      if (!editingJob) payload.driver_id = newJobDriver;
      if (!editingJob && returnTrip) Object.assign(payload, { return_trip: true, return_pickup_at: returnPickupAt, return_deadline_at: returnDeadlineAt });
      if (!editingJob && repeatFrequency !== 'none') Object.assign(payload, { repeat_frequency: repeatFrequency, repeat_count: Number(repeatCount) });
      const created = await request(editingJob ? `/jobs/${editingJob.id}` : '/jobs', session?.token, editingJob ? 'PUT' : 'POST', payload);
      setNewJobOpen(false);
      const wasEditing = !!editingJob;
      setEditingJob(null);
      const dateWasAlreadySelected = newJobDate === selectedDate;
      setSelectedDate(newJobDate);
      if (dateWasAlreadySelected) await refresh(session, newJobDate);
      Alert.alert(wasEditing ? 'Transfer güncellendi' : 'Transfer oluşturuldu', wasEditing ? 'Değişiklikler kaydedildi.' : `${created.created_jobs?.length || 1} transfer iş listesine eklendi.`);
    } catch (e) { setCreateError(e instanceof Error ? e.message : 'Transfer oluşturulamadı.'); }
    finally { setCreateBusy(false); }
  };

  const openDriverForm = (driver: Driver | null = null) => {
    setManagementKind('driver'); setEditingDriver(driver); setEditingVehicle(null);
    setManagerName(driver?.user?.name || ''); setManagerUsername(driver?.user?.username || '');
    setManagerPhone(driver?.user?.phone || ''); setManagerPassword(''); setManagerVehicleId(driver?.current_vehicle_id || null);
    setCreateError(''); setManagementOpen(true);
  };

  const openVehicleForm = (vehicle: Vehicle | null = null) => {
    setManagementKind('vehicle'); setEditingVehicle(vehicle); setEditingDriver(null);
    setVehiclePlate(vehicle?.plate || ''); setVehicleBrand(vehicle?.brand || ''); setVehicleModel(vehicle?.model || '');
    setVehicleType(vehicle?.type || ''); setVehicleCapacity(String(vehicle?.capacity ?? 4));
    setCreateError(''); setManagementOpen(true);
  };

  const openFinancePayment = (job: FinanceJob) => {
    setEditingFinanceJob(job); setFinancePaidAmount(String(job.paid_amount ?? 0));
    setFinancePaymentMethod(job.payment_method || ''); setFinancePaymentNote(job.payment_note || '');
  };

  const saveFinancePayment = async () => {
    if (!session || !editingFinanceJob) return;
    const amount = Number(financePaidAmount.replace(',', '.'));
    if (!Number.isFinite(amount) || amount < 0) return Alert.alert('Tutarı kontrol edin', 'Tahsilat tutarı sıfır veya daha büyük olmalı.');
    setFinanceBusy(true);
    try {
      await request(`/finance/jobs/${editingFinanceJob.id}`, session.token, 'PUT', {
        paid_amount: amount, payment_method: financePaymentMethod || null, payment_note: financePaymentNote.trim() || null,
      });
      const result = await request(`/finance/jobs?date=${encodeURIComponent(selectedDate)}`, session.token);
      setFinance(result.data); setEditingFinanceJob(null); Alert.alert('Tahsilat kaydedildi');
    } catch (e) { Alert.alert('Kaydedilemedi', e instanceof Error ? e.message : 'Finans kaydı güncellenemedi.'); }
    finally { setFinanceBusy(false); }
  };

  const saveManagementItem = async () => {
    if (!session) return;
    setManagementBusy(true); setCreateError('');
    try {
      if (managementKind === 'driver') {
        if (!managerName.trim() || !managerUsername.trim() || (!editingDriver && managerPassword.length < 8)) {
          setCreateError('Ad, kullanıcı adı ve yeni şoför için en az 8 karakterli şifre gerekli.'); return;
        }
        const payload: Record<string, unknown> = { name: managerName.trim(), username: managerUsername.trim(), phone: managerPhone.trim() || null, vehicle_id: managerVehicleId };
        if (managerPassword) payload.password = managerPassword;
        await request(editingDriver ? `/drivers/${editingDriver.id}` : '/drivers', session.token, editingDriver ? 'PUT' : 'POST', payload);
      } else {
        const capacity = Number(vehicleCapacity);
        if (!vehiclePlate.trim() || !vehicleModel.trim() || !Number.isInteger(capacity) || capacity < 1 || capacity > 60) {
          setCreateError('Plaka, model ve 1–60 arasında koltuk kapasitesi girin.'); return;
        }
        const payload = { plate: vehiclePlate.trim(), brand: vehicleBrand.trim() || null, model: vehicleModel.trim(), type: vehicleType.trim() || null, capacity };
        await request(editingVehicle ? `/vehicles/${editingVehicle.id}` : '/vehicles', session.token, editingVehicle ? 'PUT' : 'POST', payload);
      }
      setManagementOpen(false); await refresh(session);
    } catch (e) { setCreateError(e instanceof Error ? e.message : 'Kayıt yapılamadı.'); }
    finally { setManagementBusy(false); }
  };

  const toggleDriver = (driver: Driver) => {
    const active = !!driver.user?.is_active;
    Alert.alert(active ? 'Şoförü devre dışı bırak' : 'Şoförü etkinleştir', `${driver.user?.name || 'Şoför'} için bu işlem yapılsın mı?`, [
      { text: 'Vazgeç', style: 'cancel' },
      { text: active ? 'Devre dışı bırak' : 'Etkinleştir', style: active ? 'destructive' : 'default', onPress: async () => {
        try { await request(`/drivers/${driver.id}`, session?.token, 'PUT', { is_active: !active }); await refresh(session); }
        catch (e) { Alert.alert('Şoför güncellenemedi', e instanceof Error ? e.message : 'Tekrar deneyin.'); }
      } },
    ]);
  };

  const toggleVehicle = (vehicle: Vehicle) => {
    Alert.alert(vehicle.is_active ? 'Aracı devre dışı bırak' : 'Aracı etkinleştir', `${vehicle.plate} için bu işlem yapılsın mı?`, [
      { text: 'Vazgeç', style: 'cancel' },
      { text: vehicle.is_active ? 'Devre dışı bırak' : 'Etkinleştir', style: vehicle.is_active ? 'destructive' : 'default', onPress: async () => {
        try {
          if (vehicle.is_active) await request(`/vehicles/${vehicle.id}`, session?.token, 'DELETE');
          else await request(`/vehicles/${vehicle.id}`, session?.token, 'PUT', { is_active: true });
          await refresh(session);
        } catch (e) { Alert.alert('Araç güncellenemedi', e instanceof Error ? e.message : 'Tekrar deneyin.'); }
      } },
    ]);
  };

  const activeDrivers = useMemo(() => drivers.filter(driver => driver.user?.is_active), [drivers]);
  const assignableDrivers = useMemo(() => activeDrivers.filter(driver => driver.notifications_ready !== false), [activeDrivers]);

  const visibleJobs = useMemo(() => {
    if (!session) return [];
    const open = jobs.filter(j => !['completed', 'cancelled', 'rejected', 'no_show'].includes(j.status));
    const closed = jobs.filter(j => ['completed', 'cancelled', 'rejected', 'no_show'].includes(j.status));
    return [...open, ...closed];
  }, [jobs, session]);

  if (loadingSession) return <SafeAreaView style={styles.center}><ActivityIndicator size="large" color={COLORS.blue} /></SafeAreaView>;

  if (!session) return <SafeAreaView style={styles.safe}>
    <StatusBar barStyle="dark-content" />
    <View style={styles.loginWrap}>
      <Text style={styles.brand}>ARTIUS <Text style={styles.brandAccent}>TRANSFER</Text></Text>
      <Text style={styles.title}>Hesabına giriş yap</Text>
      <Text style={styles.muted}>Firma koduyla birlikte kullanıcı adı girin.</Text>
      <TextInput accessibilityLabel="Kullanıcı adı ve firma kodu" autoCapitalize="none" autoCorrect={false} placeholder="kullanıcıadı@firmakodu" value={username} onChangeText={setUsername} style={styles.input} />
      <TextInput accessibilityLabel="Şifre" placeholder="Şifre" secureTextEntry value={password} onChangeText={setPassword} onSubmitEditing={login} style={styles.input} />
      {error ? <Text accessibilityRole="alert" style={styles.error}>{error}</Text> : null}
      <Button label={busy ? 'Giriş yapılıyor…' : 'Giriş yap'} onPress={login} disabled={busy || !username || !password} />
      <Text style={styles.loginHint}>Örnek: gazioguz@gotransfer</Text>
    </View>
  </SafeAreaView>;

  const isDriver = session.user.role === 'driver';
  if (isDriver && !pushReady) return <SafeAreaView style={styles.safe}>
    <StatusBar barStyle="dark-content" />
    <View style={styles.pushGate}>
      <Text style={styles.pushGateIcon}>🔔</Text>
      <Text style={styles.title}>Bildirim kurulumu gerekli</Text>
      <Text style={styles.muted}>Yeni transfer atamalarını kaçırmamak ve yola çıkış hatırlatmalarını alabilmek için bu telefonda bildirimleri açın. Kurulum tamamlanmadan şoför işleri gösterilmez.</Text>
      {pushSetupMessage ? <Text accessibilityRole="alert" style={styles.error}>{pushSetupMessage}</Text> : <ActivityIndicator color={COLORS.blue} style={{ marginVertical: 14 }} />}
      {pushCanOpenSettings ? <><Button label="Telefon ayarlarını aç" onPress={() => Linking.openSettings()} /><Button secondary label="İzni verdim, tekrar kontrol et" onPress={enablePushNotifications} disabled={pushBusy} /></> : <Button label={pushBusy ? 'Kuruluyor…' : 'Bildirimleri kur ve devam et'} onPress={enablePushNotifications} disabled={pushBusy} />}
      <Text style={styles.loginHint}>Şoför bildirimleri Expo Go’da çalışmaz; EAS ile hazırlanmış geliştirme sürümünü kullanın.</Text>
    </View>
  </SafeAreaView>;
  return <SafeAreaView style={styles.safe}>
    <StatusBar barStyle="dark-content" />
    <View style={styles.header}>
      <View><Text style={styles.tenant}>{session.tenant.name}</Text><Text style={styles.headerTitle}>{isDriver ? `Merhaba, ${session.user.name.split(' ')[0]}` : (activeTab === 'drivers' ? 'Şoför yönetimi' : activeTab === 'vehicles' ? 'Araç yönetimi' : activeTab === 'reports' ? 'Günlük rapor' : activeTab === 'finance' ? 'Finans' : 'Günlük transferler')}</Text></View>
      <View style={styles.headerActions}>
        {!isDriver && !['reports', 'finance'].includes(activeTab) ? <Pressable accessibilityRole="button" onPress={activeTab === 'drivers' ? () => openDriverForm() : activeTab === 'vehicles' ? () => openVehicleForm() : openNewJob} style={styles.headerButton}><Text style={styles.headerButtonText}>{activeTab === 'drivers' ? '+ Şoför' : activeTab === 'vehicles' ? '+ Araç' : '+ Yeni transfer'}</Text></Pressable> : null}
        {isDriver ? <View style={styles.notificationButton}><Text style={styles.notificationButtonText}>{pushToken ? '🔔 Açık' : ''}</Text></View> : null}
        <Pressable accessibilityRole="button" onPress={() => signOut()}><Text style={styles.logout}>Çıkış</Text></Pressable>
      </View>
    </View>
    <View style={styles.dateBar}>
      <Pressable accessibilityRole="button" accessibilityLabel="Önceki dönem" style={styles.dateArrow} onPress={() => setSelectedDate(value => activeTab === 'reports' ? shiftPeriodDate(value, reportPeriod, -1) : shiftDate(value, -1))}><Text style={styles.dateArrowText}>‹</Text></Pressable>
      <View style={styles.dateCenter}><Text style={styles.dateText}>{selectedDate ? displayDate(selectedDate, session.tenant.timezone || 'Europe/Istanbul') : 'Tarih seçiliyor…'}</Text><Text style={styles.dateCount}>{activeTab === 'finance' ? (finance?.jobs.length ?? 0) : jobs.length} {activeTab === 'finance' ? 'mali kayıt' : 'transfer'}</Text></View>
      <Pressable accessibilityRole="button" accessibilityLabel="Sonraki dönem" style={styles.dateArrow} onPress={() => setSelectedDate(value => activeTab === 'reports' ? shiftPeriodDate(value, reportPeriod, 1) : shiftDate(value, 1))}><Text style={styles.dateArrowText}>›</Text></Pressable>
      {selectedDate && selectedDate !== dateInZone(session.tenant.timezone || 'Europe/Istanbul') ? <Pressable accessibilityRole="button" style={styles.todayButton} onPress={() => setSelectedDate(dateInZone(session.tenant.timezone || 'Europe/Istanbul'))}><Text style={styles.todayText}>Bugün</Text></Pressable> : null}
    </View>
    {!isDriver ? <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={styles.tabs}>
      {([['jobs', 'Transferler'], ['drivers', 'Şoförler'], ['vehicles', 'Araçlar'], ...(session.user.role === 'company_admin' ? [['reports', 'Raporlar'], ['finance', 'Finans'] as [Tab, string]] : [])] as [Tab, string][]).map(([tab, label]) => <Pressable key={tab} onPress={() => setActiveTab(tab)} style={[styles.tab, activeTab === tab && styles.tabActive]}><Text style={[styles.tabText, activeTab === tab && styles.tabTextActive]}>{label}</Text></Pressable>)}
    </ScrollView> : null}
    {!isDriver && !pushToken ? <View style={styles.staffPushBanner}><View style={styles.staffPushCopy}><Text style={styles.driverChoiceName}>Durum bildirimlerini al</Text><Text style={styles.muted}>Şoför kabul, ret, yola çıkış ve tamamlanma güncellemeleri bu cihaza gönderilir.</Text>{pushSetupMessage ? <Text style={styles.addressError}>{pushSetupMessage}</Text> : null}</View><Button secondary label={pushBusy ? 'Kuruluyor…' : 'Bildirimleri aç'} onPress={enablePushNotifications} disabled={pushBusy} /></View> : null}
    {activeTab === 'reports' && session.user.role === 'company_admin' ? <View style={styles.reportPeriodRow}>{([['daily', 'Günlük'], ['weekly', 'Haftalık'], ['monthly', 'Aylık'], ['yearly', 'Yıllık']] as [ReportPeriod, string][]).map(([period, label]) => <Pressable key={period} onPress={() => setReportPeriod(period)} style={[styles.periodChip, reportPeriod === period && styles.periodChipActive]}><Text style={[styles.tabText, reportPeriod === period && styles.tabTextActive]}>{label}</Text></Pressable>)}</View> : null}
    {error ? <Text style={styles.errorBanner}>{error}</Text> : null}
    {activeTab === 'jobs' || isDriver ? <ScrollView contentContainerStyle={styles.list} refreshControl={<RefreshControl refreshing={refreshing} onRefresh={async () => { setRefreshing(true); await refresh(); setRefreshing(false); }} />}>
      {visibleJobs.length === 0 ? <View style={styles.empty}><Text style={styles.emptyTitle}>Şu an gösterilecek iş yok</Text><Text style={styles.muted}>Yeni işler geldiğinde bu listeyi aşağı çekerek yenileyin.</Text></View> : visibleJobs.map(job => {
        const actions = isDriver ? (NEXT[job.status] || []) : [];
        const editable = !isDriver && ['created', 'assigned', 'rejected'].includes(job.status);
        return <View key={job.id} style={styles.card}>
          <View style={styles.cardTop}><View><Text style={styles.code}>{job.code}</Text>{job.series_id ? <Text style={styles.seriesMeta}>{job.series_leg === 'return' ? 'Dönüş' : job.series_leg === 'outbound' ? 'Gidiş' : 'Tekrarlı'}{job.series_frequency === 'daily' ? ' · Her gün' : job.series_frequency === 'weekly' ? ' · Her hafta' : ''}{job.series_occurrence ? ` · ${job.series_occurrence}. tekrar` : ''}</Text> : null}</View><Text style={[styles.badge, ['completed', 'no_show'].includes(job.status) && styles.badgeDone]}>{STATUS[job.status] || job.status}</Text></View>
          <Text style={styles.time}>{time(job.pickup_at, session.tenant.timezone)} alış · en geç {time(job.deadline_at, session.tenant.timezone)}</Text>
          <View style={styles.route}><Text style={styles.routeLabel}>ALIŞ</Text><Text style={styles.routeText}>{job.pickup_address}</Text><Text style={styles.routeLabel}>BIRAKIŞ</Text><Text style={styles.routeText}>{job.dropoff_address}</Text></View>
          <View style={styles.mapActions}>
            <Pressable accessibilityRole="button" onPress={() => openMap(job.pickup_address, job.pickup_lat, job.pickup_lng)}><Text style={styles.mapLink}>Alışa git ↗</Text></Pressable>
            <Pressable accessibilityRole="button" onPress={() => openMap(job.dropoff_address, job.dropoff_lat, job.dropoff_lng)}><Text style={styles.mapLink}>Bırakışa git ↗</Text></Pressable>
          </View>
          <View style={styles.customer}><Text style={styles.customerName}>{job.customer_name} · {job.pax_count} kişi</Text>{job.flight_no ? <Text style={styles.muted}>Uçuş: {job.flight_no}</Text> : null}{job.customer_phone ? <Text style={styles.phone}>{job.customer_phone}</Text> : null}{!isDriver && job.driver?.user?.name ? <Text style={styles.muted}>Şoför: {job.driver.user.name}</Text> : null}</View>
          {!isDriver && job.driver_id && ['assigned', 'accepted'].includes(job.status) ? <View style={styles.departureCheck}>
            <Text style={[styles.muted, job.needs_driver_check && styles.departureWarning]}>{job.departure_overdue ? 'Alış saati geçti; şoför yola çıktığını işaretlemedi.' : job.needs_driver_check ? 'Alışa 15 dakikadan az kaldı; şoför yola çıktığını işaretlemedi.' : job.status === 'accepted' ? 'İş kabul edildi; yola çıkış bekleniyor.' : 'Şoförün işi kabul etmesi bekleniyor.'}</Text>
            <Button secondary label="Şoföre hatırlat" onPress={() => remindDriver(job)} disabled={busy} />
          </View> : null}
          {actions.length ? <View style={styles.actions}>{actions.map(action => <View key={action.value} style={styles.action}><Button secondary={action.value === 'rejected' || action.value === 'no_show'} label={action.label} onPress={() => changeStatus(job, action.value)} disabled={busy} /></View>)}</View> : null}
          {editable ? <View style={styles.actions}><View style={styles.action}><Button secondary label="Transfer bilgilerini düzenle" onPress={() => openEditJob(job)} disabled={busy} /></View></View> : null}
          {!isDriver && !['completed', 'cancelled', 'rejected', 'no_show'].includes(job.status) ? <View style={styles.actions}>
            <View style={styles.action}><Button secondary label={job.driver_id ? 'Şoförü değiştir' : 'Şoför ata'} onPress={() => setAssigningJob(job)} disabled={busy} /></View>
            <View style={styles.action}><Button secondary label="İşi iptal et" onPress={() => confirmCancel(job)} disabled={busy} /></View>
          </View> : null}
        </View>;
      })}
      <Text style={styles.footer}>İş listesi hassas müşteri bilgileri içerir. Cihazınızı kilitli tutun.</Text>
    </ScrollView> : activeTab === 'drivers' ? <ScrollView contentContainerStyle={styles.list} refreshControl={<RefreshControl refreshing={refreshing} onRefresh={async () => { setRefreshing(true); await refresh(); setRefreshing(false); }} />}>
      {drivers.map(driver => <View key={driver.id} style={styles.card}><View style={styles.cardTop}><Text style={styles.code}>{driver.user?.name || `Şoför ${driver.id}`}</Text><Text style={[styles.badge, driver.user?.is_active ? styles.badgeDone : styles.badgeInactive]}>{driver.user?.is_active ? 'Etkin' : 'Devre dışı'}</Text></View><Text style={styles.muted}>@{driver.user?.username || 'kullanıcı adı yok'} · {driver.user?.phone || 'Telefon yok'}</Text><Text style={styles.muted}>Araç: {driver.vehicle?.plate || 'Atanmamış'}</Text><Text style={driver.notifications_ready === false ? styles.departureWarning : styles.muted}>{driver.notifications_ready === false ? 'Bildirim kurulumu gerekli · iş atanamaz' : 'Bildirimler hazır'}</Text><View style={styles.actions}><View style={styles.action}><Button secondary label="Düzenle" onPress={() => openDriverForm(driver)} /></View><View style={styles.action}><Button secondary label={driver.user?.is_active ? 'Devre dışı bırak' : 'Etkinleştir'} onPress={() => toggleDriver(driver)} /></View></View></View>)}
      {!drivers.length ? <View style={styles.empty}><Text style={styles.emptyTitle}>Henüz şoför yok</Text></View> : null}
    </ScrollView> : activeTab === 'vehicles' ? <ScrollView contentContainerStyle={styles.list} refreshControl={<RefreshControl refreshing={refreshing} onRefresh={async () => { setRefreshing(true); await refresh(); setRefreshing(false); }} />}>
      {vehicles.map(vehicle => <View key={vehicle.id} style={styles.card}><View style={styles.cardTop}><Text style={styles.code}>{vehicle.plate}</Text><Text style={[styles.badge, vehicle.is_active ? styles.badgeDone : styles.badgeInactive]}>{vehicle.is_active ? 'Etkin' : 'Devre dışı'}</Text></View><Text style={styles.driverChoiceName}>{[vehicle.brand, vehicle.model].filter(Boolean).join(' ')}</Text><Text style={styles.muted}>{vehicle.type || 'Araç tipi belirtilmemiş'} · {vehicle.capacity} koltuk</Text><View style={styles.actions}><View style={styles.action}><Button secondary label="Düzenle" onPress={() => openVehicleForm(vehicle)} /></View><View style={styles.action}><Button secondary label={vehicle.is_active ? 'Devre dışı bırak' : 'Etkinleştir'} onPress={() => toggleVehicle(vehicle)} /></View></View></View>)}
      {!vehicles.length ? <View style={styles.empty}><Text style={styles.emptyTitle}>Henüz araç yok</Text></View> : null}
    </ScrollView> : activeTab === 'finance' && session.user.role === 'company_admin' ? <ScrollView contentContainerStyle={styles.list} refreshControl={<RefreshControl refreshing={refreshing} onRefresh={async () => { setRefreshing(true); try { const result = await request(`/finance/jobs?date=${encodeURIComponent(selectedDate)}`, session.token); setFinance(result.data); } catch (e) { setError(e instanceof Error ? e.message : 'Finans kayıtları alınamadı.'); } setRefreshing(false); }} />}>
      {!finance ? <View style={styles.empty}><Text style={styles.emptyTitle}>Finans kayıtları yükleniyor…</Text></View> : <>
        <View style={styles.card}><Text style={styles.modalTitle}>Günlük finans özeti</Text><View style={styles.reportGrid}>{[['Gelir', money(finance.revenue)], ['Tahsil edildi', money(finance.received)], ['Bekleyen', money(finance.outstanding)], ['Araç giderleri', money(finance.vehicle_expenses_total)], ['Transfer yakıtı', money(finance.fuel_cost)], ['Diğer transfer gideri', money(finance.other_expenses)]].map(([label, value]) => <View key={String(label)} style={styles.reportTile}><Text style={styles.reportValue}>{value}</Text><Text style={styles.muted}>{label}</Text></View>)}</View></View>
        {finance.jobs.map(job => { const price = Number(job.price) || 0, paid = Number(job.paid_amount) || 0; const status = !job.price ? 'Gelir girilmemiş' : paid >= price ? 'Ödendi' : paid > 0 ? 'Kısmi ödendi' : 'Ödenmedi'; return <View key={job.id} style={styles.card}><View style={styles.cardTop}><Text style={styles.code}>{job.code}</Text><Text style={styles.badge}>{status}</Text></View><Text style={styles.muted}>{job.customer_name} · {STATUS[job.status] || job.status}</Text><View style={styles.reportGrid}><View style={styles.reportTile}><Text style={styles.driverChoiceName}>{money(price)}</Text><Text style={styles.muted}>Gelir</Text></View><View style={styles.reportTile}><Text style={styles.driverChoiceName}>{money(paid)}</Text><Text style={styles.muted}>Tahsil edilen</Text></View><View style={styles.reportTile}><Text style={styles.driverChoiceName}>{money(Math.max(0, price - paid))}</Text><Text style={styles.muted}>Kalan</Text></View></View><Button secondary label="Tahsilatı düzenle" onPress={() => openFinancePayment(job)} /></View>; })}
        {!finance.jobs.length ? <View style={styles.empty}><Text style={styles.emptyTitle}>Bu tarihte finans kaydı yok</Text></View> : null}
      </>}
    </ScrollView> : <ScrollView contentContainerStyle={styles.list} refreshControl={<RefreshControl refreshing={refreshing} onRefresh={async () => { setRefreshing(true); await refresh(); setRefreshing(false); }} />}>
      {!report ? <View style={styles.empty}><Text style={styles.emptyTitle}>Rapor yükleniyor…</Text></View> : <><View style={styles.card}><Text style={styles.modalTitle}>Günlük özet</Text><Text style={styles.muted}>{displayDate(selectedDate, session.tenant.timezone || 'Europe/Istanbul')}</Text><View style={styles.reportGrid}>{[['Toplam transfer', report.total_jobs], ['Aktif işler', report.active_jobs], ['Şoför bekliyor', report.waiting_jobs], ['Tamamlanan', report.completed_jobs], ['İptal edilen', report.cancelled_jobs], ['Yolcu gelmedi', report.no_show_jobs]].map(([label, value]) => <View key={String(label)} style={styles.reportTile}><Text style={styles.reportValue}>{value}</Text><Text style={styles.muted}>{label}</Text></View>)}</View></View><View style={styles.card}><Text style={styles.driverChoiceName}>Tamamlanan işlerin geliri</Text><Text style={styles.reportRevenue}>{new Intl.NumberFormat('tr-TR', { style: 'currency', currency: 'TRY' }).format(report.revenue_completed)}</Text><Text style={styles.muted}>{report.priced_completed_jobs} işte fiyat kaydı var</Text></View></>}
    </ScrollView>}
    <Modal visible={!!assigningJob} transparent animationType="slide" onRequestClose={() => setAssigningJob(null)}>
      <View style={styles.modalBackdrop}><View style={styles.modalCard}>
        <View style={styles.modalHeading}><Text style={styles.modalTitle}>Şoför ata</Text><Pressable onPress={() => setAssigningJob(null)}><Text style={styles.logout}>Kapat</Text></Pressable></View>
        <Text style={styles.muted}>{assigningJob?.code} · Etkin şoförlerden birini seçin.</Text>
        <ScrollView style={styles.driverChoices}>
          <Pressable disabled={busy} style={styles.driverChoice} onPress={() => assigningJob && assignDriver(assigningJob, null)}><Text style={styles.driverChoiceName}>Atamayı kaldır</Text></Pressable>
          {activeDrivers.map(driver => <Pressable key={driver.id} disabled={busy || driver.notifications_ready === false} style={styles.driverChoice} onPress={() => assigningJob && assignDriver(assigningJob, driver.id)}>
            <View><Text style={styles.driverChoiceName}>{driver.user?.name || `Şoför ${driver.id}`}</Text><Text style={driver.notifications_ready === false ? styles.departureWarning : styles.muted}>{driver.notifications_ready === false ? 'Bildirim kurulumu gerekli' : driver.vehicle?.plate || 'Araç atanmadı'}</Text></View>
            <Text style={styles.choose}>Seç</Text>
          </Pressable>)}
          {!activeDrivers.length ? <Text style={styles.emptyNote}>Etkin şoför bulunamadı.</Text> : null}
        </ScrollView>
      </View></View>
    </Modal>
    <Modal visible={!!editingFinanceJob} transparent animationType="slide" onRequestClose={() => setEditingFinanceJob(null)}>
      <View style={styles.modalBackdrop}><View style={[styles.modalCard, styles.createSheet]}>
        <View style={styles.modalHeading}><Text style={styles.modalTitle}>Tahsilat · {editingFinanceJob?.code}</Text><Pressable onPress={() => setEditingFinanceJob(null)}><Text style={styles.logout}>Kapat</Text></Pressable></View>
        <ScrollView style={styles.createForm} contentContainerStyle={styles.createFormContent} keyboardShouldPersistTaps="handled">
          <Text style={styles.muted}>Transfer geliri: {money(editingFinanceJob?.price)}</Text>
          <Text style={styles.formLabel}>Tahsil edilen toplam (₺)</Text><TextInput accessibilityLabel="Tahsil edilen toplam" keyboardType="decimal-pad" value={financePaidAmount} onChangeText={setFinancePaidAmount} style={styles.input} />
          <Text style={styles.formLabel}>Ödeme yöntemi</Text><View style={styles.driverPills}>{[['', 'Belirtilmedi'], ['cash', 'Nakit'], ['card', 'Kart'], ['bank', 'Havale'], ['online', 'Çevrimiçi'], ['other', 'Diğer']].map(([value, label]) => <Pressable key={value || 'none'} onPress={() => setFinancePaymentMethod(value)} style={[styles.driverPill, financePaymentMethod === value && styles.driverPillSelected]}><Text style={[styles.driverPillText, financePaymentMethod === value && styles.driverPillTextSelected]}>{label}</Text></Pressable>)}</View>
          <Text style={styles.formLabel}>Tahsilat notu</Text><TextInput accessibilityLabel="Tahsilat notu" value={financePaymentNote} onChangeText={setFinancePaymentNote} style={styles.input} placeholder="İsteğe bağlı" />
          {!editingFinanceJob?.price ? <Text style={styles.addressHint}>Önce transfer gelirini web panelindeki Finans ekranından kaydedin.</Text> : null}
        </ScrollView>
        <View style={styles.createActions}><View style={styles.action}><Button secondary label="Vazgeç" onPress={() => setEditingFinanceJob(null)} disabled={financeBusy} /></View><View style={styles.action}><Button label={financeBusy ? 'Kaydediliyor…' : 'Kaydet'} onPress={saveFinancePayment} disabled={financeBusy || !editingFinanceJob?.price} /></View></View>
      </View></View>
    </Modal>
    <Modal visible={newJobOpen} transparent animationType="slide" onRequestClose={() => setNewJobOpen(false)}>
      <View style={styles.modalBackdrop}><View style={[styles.modalCard, styles.createSheet]}>
        <View style={styles.modalHeading}><Text style={styles.modalTitle}>{editingJob ? 'Transferi düzenle' : 'Yeni transfer'}</Text><Pressable onPress={() => setNewJobOpen(false)}><Text style={styles.logout}>Kapat</Text></Pressable></View>
        <ScrollView style={styles.createForm} contentContainerStyle={styles.createFormContent} keyboardShouldPersistTaps="handled">
          <Text style={styles.formLabel}>Transfer tarihi</Text>
          <View style={styles.formDateRow}>
            <Pressable style={styles.dateArrow} onPress={() => setNewJobDate(value => { const next = shiftDate(value, -1); if (returnDate === value) setReturnDate(next); return next; })}><Text style={styles.dateArrowText}>‹</Text></Pressable>
            <Text style={styles.formDate}>{newJobDate ? displayDate(newJobDate, session.tenant.timezone || 'Europe/Istanbul') : ''}</Text>
            <Pressable style={styles.dateArrow} onPress={() => setNewJobDate(value => { const next = shiftDate(value, 1); if (returnDate === value) setReturnDate(next); return next; })}><Text style={styles.dateArrowText}>›</Text></Pressable>
          </View>
          {newJobOpen ? <AddressPicker key="pickup" title="Alış adresi" authToken={session.token} savedPlaces={savedPlaces} onSelect={setPickup} initial={editingJob ? { label: editingJob.pickup_address, lat: Number(editingJob.pickup_lat), lng: Number(editingJob.pickup_lng) } : null} /> : null}
          {newJobOpen ? <AddressPicker key="dropoff" title="Bırakış adresi" authToken={session.token} savedPlaces={savedPlaces} onSelect={setDropoff} initial={editingJob ? { label: editingJob.dropoff_address, lat: Number(editingJob.dropoff_lat), lng: Number(editingJob.dropoff_lng) } : null} /> : null}
          <View style={styles.formTwoColumns}>
            <View style={styles.formColumn}><Text style={styles.formLabel}>Alış saati</Text><TextInput accessibilityLabel="Alış saati" value={pickupTime} onChangeText={setPickupTime} keyboardType="numbers-and-punctuation" maxLength={5} placeholder="14:30" style={styles.input} /></View>
            <View style={styles.formColumn}><Text style={styles.formLabel}>En geç bırakış</Text><TextInput accessibilityLabel="En geç bırakış" value={deadlineTime} onChangeText={setDeadlineTime} keyboardType="numbers-and-punctuation" maxLength={5} placeholder="15:45" style={styles.input} /></View>
          </View>
          {!editingJob ? <>
            <Pressable accessibilityRole="checkbox" accessibilityState={{ checked: returnTrip }} onPress={() => setReturnTrip(value => !value)} style={styles.repeatToggle}><Text style={styles.repeatToggleText}>{returnTrip ? '☑' : '☐'}  Gidiş dönüş transfer oluştur</Text></Pressable>
            {returnTrip ? <>
              <Text style={styles.formLabel}>Dönüş tarihi (YYYY-AA-GG)</Text><TextInput accessibilityLabel="Dönüş tarihi" value={returnDate} onChangeText={setReturnDate} keyboardType="numbers-and-punctuation" maxLength={10} placeholder={newJobDate} style={styles.input} />
              <View style={styles.formTwoColumns}><View style={styles.formColumn}><Text style={styles.formLabel}>Dönüş alış saati</Text><TextInput accessibilityLabel="Dönüş alış saati" value={returnPickupTime} onChangeText={setReturnPickupTime} keyboardType="numbers-and-punctuation" maxLength={5} style={styles.input} /></View><View style={styles.formColumn}><Text style={styles.formLabel}>Dönüş bırakış saati</Text><TextInput accessibilityLabel="Dönüş bırakış saati" value={returnDeadlineTime} onChangeText={setReturnDeadlineTime} keyboardType="numbers-and-punctuation" maxLength={5} style={styles.input} /></View></View>
            </> : null}
            <Text style={styles.formLabel}>Tekrar sıklığı</Text><View style={styles.driverPills}>{([['none', 'Tek sefer'], ['daily', 'Her gün'], ['weekly', 'Her hafta']] as ['none' | 'daily' | 'weekly', string][]).map(([value, label]) => <Pressable key={value} onPress={() => setRepeatFrequency(value)} style={[styles.driverPill, repeatFrequency === value && styles.driverPillSelected]}><Text style={[styles.driverPillText, repeatFrequency === value && styles.driverPillTextSelected]}>{label}</Text></Pressable>)}</View>
            {repeatFrequency !== 'none' ? <><Text style={styles.formLabel}>Toplam tekrar sayısı (2–30)</Text><TextInput accessibilityLabel="Tekrar sayısı" value={repeatCount} onChangeText={setRepeatCount} keyboardType="number-pad" style={styles.input} /></> : null}
          </> : null}
          <Text style={styles.formLabel}>Müşteri adı</Text><TextInput accessibilityLabel="Müşteri adı" value={customerName} onChangeText={setCustomerName} style={styles.input} placeholder="Ad soyad" />
          <Text style={styles.formLabel}>Telefon (isteğe bağlı)</Text><TextInput accessibilityLabel="Telefon" value={customerPhone} onChangeText={setCustomerPhone} keyboardType="phone-pad" style={styles.input} placeholder="+90" />
          <View style={styles.formTwoColumns}>
            <View style={styles.formColumn}><Text style={styles.formLabel}>Yolcu</Text><TextInput accessibilityLabel="Yolcu sayısı" value={passengerCount} onChangeText={setPassengerCount} keyboardType="number-pad" style={styles.input} /></View>
            <View style={styles.formColumn}><Text style={styles.formLabel}>Bagaj</Text><TextInput accessibilityLabel="Bagaj sayısı" value={luggageCount} onChangeText={setLuggageCount} keyboardType="number-pad" style={styles.input} /></View>
          </View>
          <Text style={styles.formLabel}>Uçuş numarası (isteğe bağlı)</Text><TextInput accessibilityLabel="Uçuş numarası" value={flightNumber} onChangeText={setFlightNumber} autoCapitalize="characters" style={styles.input} placeholder="TK 2412" />
          {!editingJob && session.user.role === 'company_admin' ? <><Text style={styles.formLabel}>Transfer geliri (₺, isteğe bağlı)</Text><TextInput accessibilityLabel="Transfer geliri" value={jobPrice} onChangeText={setJobPrice} keyboardType="decimal-pad" style={styles.input} placeholder="0,00" /></> : null}
          <Text style={styles.formLabel}>Not (isteğe bağlı)</Text><TextInput accessibilityLabel="Transfer notu" value={jobNotes} onChangeText={setJobNotes} multiline numberOfLines={3} style={[styles.input, styles.notesInput]} placeholder="Operasyon notu" />
          {assignableDrivers.length ? <View><Text style={styles.formLabel}>Şoför (isteğe bağlı)</Text><View style={styles.driverPills}>
            <Pressable onPress={() => setNewJobDriver(null)} style={[styles.driverPill, newJobDriver === null && styles.driverPillSelected]}><Text style={[styles.driverPillText, newJobDriver === null && styles.driverPillTextSelected]}>Sonra ata</Text></Pressable>
            {assignableDrivers.map(driver => <Pressable key={driver.id} onPress={() => setNewJobDriver(driver.id)} style={[styles.driverPill, newJobDriver === driver.id && styles.driverPillSelected]}><Text style={[styles.driverPillText, newJobDriver === driver.id && styles.driverPillTextSelected]}>{driver.user?.name || `Şoför ${driver.id}`}</Text></Pressable>)}
          </View></View> : null}
          {createError ? <Text accessibilityRole="alert" style={styles.addressError}>{createError}</Text> : null}
        </ScrollView>
        <View style={styles.createActions}><View style={styles.action}><Button secondary label="Vazgeç" onPress={() => setNewJobOpen(false)} disabled={createBusy} /></View><View style={styles.action}><Button label={createBusy ? 'Kaydediliyor…' : editingJob ? 'Değişiklikleri kaydet' : 'Transferi kaydet'} onPress={createJob} disabled={createBusy} /></View></View>
      </View></View>
    </Modal>
    <Modal visible={managementOpen} transparent animationType="slide" onRequestClose={() => setManagementOpen(false)}>
      <View style={styles.modalBackdrop}><View style={[styles.modalCard, styles.createSheet]}><View style={styles.modalHeading}><Text style={styles.modalTitle}>{managementKind === 'driver' ? (editingDriver ? 'Şoförü düzenle' : 'Yeni şoför') : (editingVehicle ? 'Aracı düzenle' : 'Yeni araç')}</Text><Pressable onPress={() => setManagementOpen(false)}><Text style={styles.logout}>Kapat</Text></Pressable></View>
        <ScrollView style={styles.createForm} contentContainerStyle={styles.createFormContent} keyboardShouldPersistTaps="handled">
          {managementKind === 'driver' ? <>
            <Text style={styles.formLabel}>Ad soyad</Text><TextInput accessibilityLabel="Şoför adı" value={managerName} onChangeText={setManagerName} style={styles.input} />
            <Text style={styles.formLabel}>Kullanıcı adı</Text><TextInput accessibilityLabel="Şoför kullanıcı adı" autoCapitalize="none" value={managerUsername} onChangeText={setManagerUsername} style={styles.input} />
            <Text style={styles.formLabel}>Telefon</Text><TextInput accessibilityLabel="Şoför telefonu" value={managerPhone} onChangeText={setManagerPhone} keyboardType="phone-pad" style={styles.input} />
            <Text style={styles.formLabel}>{editingDriver ? 'Yeni şifre (boş bırakılırsa değişmez)' : 'Şifre (en az 8 karakter)'}</Text><TextInput accessibilityLabel="Şoför şifresi" value={managerPassword} onChangeText={setManagerPassword} secureTextEntry style={styles.input} />
            <Text style={styles.formLabel}>Araç</Text><View style={styles.driverPills}><Pressable onPress={() => setManagerVehicleId(null)} style={[styles.driverPill, managerVehicleId === null && styles.driverPillSelected]}><Text style={styles.driverPillText}>Atama yok</Text></Pressable>{vehicles.filter(v => v.is_active).map(vehicle => <Pressable key={vehicle.id} onPress={() => setManagerVehicleId(vehicle.id)} style={[styles.driverPill, managerVehicleId === vehicle.id && styles.driverPillSelected]}><Text style={styles.driverPillText}>{vehicle.plate}</Text></Pressable>)}</View>
          </> : <>
            <Text style={styles.formLabel}>Plaka</Text><TextInput accessibilityLabel="Araç plakası" autoCapitalize="characters" value={vehiclePlate} onChangeText={setVehiclePlate} style={styles.input} />
            <Text style={styles.formLabel}>Marka</Text><TextInput accessibilityLabel="Araç markası" value={vehicleBrand} onChangeText={setVehicleBrand} style={styles.input} />
            <Text style={styles.formLabel}>Model</Text><TextInput accessibilityLabel="Araç modeli" value={vehicleModel} onChangeText={setVehicleModel} style={styles.input} />
            <Text style={styles.formLabel}>Araç tipi</Text><TextInput accessibilityLabel="Araç tipi" value={vehicleType} onChangeText={setVehicleType} style={styles.input} />
            <Text style={styles.formLabel}>Yolcu kapasitesi</Text><TextInput accessibilityLabel="Araç kapasitesi" keyboardType="number-pad" value={vehicleCapacity} onChangeText={setVehicleCapacity} style={styles.input} />
          </>}
          {createError ? <Text accessibilityRole="alert" style={styles.addressError}>{createError}</Text> : null}
        </ScrollView><View style={styles.createActions}><View style={styles.action}><Button secondary label="Vazgeç" onPress={() => setManagementOpen(false)} disabled={managementBusy} /></View><View style={styles.action}><Button label={managementBusy ? 'Kaydediliyor…' : 'Kaydet'} onPress={saveManagementItem} disabled={managementBusy} /></View></View>
      </View></View>
    </Modal>
  </SafeAreaView>;
}

const styles = StyleSheet.create({
  safe: { flex: 1, backgroundColor: COLORS.pale }, center: { flex: 1, alignItems: 'center', justifyContent: 'center', backgroundColor: COLORS.pale },
  loginWrap: { flex: 1, justifyContent: 'center', padding: 26 }, brand: { color: COLORS.ink, fontSize: 15, letterSpacing: 2, fontWeight: '900', marginBottom: 42 }, brandAccent: { color: COLORS.blue },
  title: { color: COLORS.ink, fontSize: 28, fontWeight: '800', marginBottom: 8 }, muted: { color: COLORS.muted, fontSize: 14, lineHeight: 21 },
  input: { borderColor: COLORS.line, borderWidth: 1, borderRadius: 12, paddingHorizontal: 15, paddingVertical: 14, backgroundColor: COLORS.white, fontSize: 16, color: COLORS.ink, marginTop: 14 },
  button: { backgroundColor: COLORS.blue, borderRadius: 11, minHeight: 48, paddingHorizontal: 16, alignItems: 'center', justifyContent: 'center' }, buttonSecondary: { backgroundColor: COLORS.white, borderColor: COLORS.line, borderWidth: 1 }, buttonText: { color: COLORS.white, fontWeight: '700', fontSize: 15 }, buttonTextSecondary: { color: COLORS.ink }, pressed: { opacity: 0.82 }, disabled: { opacity: 0.5 },
  loginHint: { color: COLORS.muted, fontSize: 12, marginTop: 18, textAlign: 'center' }, error: { color: COLORS.red, marginVertical: 10, lineHeight: 20 }, errorBanner: { color: COLORS.red, backgroundColor: '#FCECEC', padding: 12, marginHorizontal: 16, borderRadius: 10 },
  header: { paddingHorizontal: 18, paddingTop: 16, paddingBottom: 13, flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center' }, tenant: { color: COLORS.muted, fontSize: 13, marginBottom: 3 }, headerTitle: { fontSize: 23, color: COLORS.ink, fontWeight: '800' }, logout: { color: COLORS.blue, fontWeight: '700', padding: 8 },
  headerActions: { alignItems: 'center', flexDirection: 'row', gap: 4 }, headerButton: { paddingHorizontal: 11, paddingVertical: 10, borderRadius: 10, backgroundColor: COLORS.blue }, headerButtonText: { color: COLORS.white, fontSize: 12, fontWeight: '700' }, notificationButton: { paddingHorizontal: 8, paddingVertical: 8 }, notificationButtonText: { color: COLORS.blue, fontSize: 12, fontWeight: '700' },
  tabs: { paddingHorizontal: 15, paddingBottom: 9, gap: 8 }, tab: { paddingHorizontal: 15, paddingVertical: 9, borderRadius: 20, backgroundColor: COLORS.white, borderWidth: 1, borderColor: COLORS.line }, tabActive: { backgroundColor: COLORS.blue, borderColor: COLORS.blue }, tabText: { color: COLORS.ink, fontWeight: '700', fontSize: 13 }, tabTextActive: { color: COLORS.white },
  reportPeriodRow: { flexDirection: 'row', justifyContent: 'center', gap: 7, paddingHorizontal: 12, paddingBottom: 10 }, periodChip: { paddingHorizontal: 12, paddingVertical: 8, borderRadius: 18, borderWidth: 1, borderColor: COLORS.line, backgroundColor: COLORS.white }, periodChipActive: { backgroundColor: COLORS.blue, borderColor: COLORS.blue },
  staffPushBanner: { marginHorizontal: 15, marginBottom: 10, padding: 12, borderRadius: 14, borderWidth: 1, borderColor: COLORS.line, backgroundColor: COLORS.white, gap: 10 }, staffPushCopy: { gap: 4 },
  reportGrid: { flexDirection: 'row', flexWrap: 'wrap', marginTop: 12 }, reportTile: { width: '50%', paddingVertical: 13, paddingHorizontal: 8, borderTopWidth: 1, borderTopColor: COLORS.line }, reportValue: { color: COLORS.ink, fontSize: 23, fontWeight: '800' }, reportRevenue: { color: COLORS.green, fontSize: 26, fontWeight: '800', marginTop: 10 }, badgeInactive: { backgroundColor: '#EEF1F4', color: COLORS.muted },
  dateBar: { flexDirection: 'row', alignItems: 'center', marginHorizontal: 15, marginBottom: 9, backgroundColor: COLORS.white, borderRadius: 13, borderColor: COLORS.line, borderWidth: 1, paddingHorizontal: 8, minHeight: 58 }, dateArrow: { width: 42, height: 46, alignItems: 'center', justifyContent: 'center' }, dateArrowText: { color: COLORS.blue, fontSize: 30, lineHeight: 34 }, dateCenter: { flex: 1, alignItems: 'center' }, dateText: { color: COLORS.ink, fontSize: 14, fontWeight: '700', textTransform: 'capitalize' }, dateCount: { color: COLORS.muted, fontSize: 12, marginTop: 2 }, todayButton: { paddingHorizontal: 9, paddingVertical: 8, backgroundColor: '#E9F3FC', borderRadius: 9 }, todayText: { color: COLORS.blue, fontWeight: '700', fontSize: 12 },
  list: { padding: 15, paddingTop: 6, gap: 12 }, card: { backgroundColor: COLORS.white, padding: 15, borderRadius: 16, borderColor: COLORS.line, borderWidth: 1 }, cardTop: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center' }, code: { color: COLORS.ink, fontWeight: '800', fontSize: 16 }, seriesMeta: { color: COLORS.muted, fontSize: 11, fontWeight: '700', marginTop: 2 }, badge: { color: COLORS.blue, backgroundColor: '#E9F3FC', paddingHorizontal: 10, paddingVertical: 5, borderRadius: 20, fontSize: 12, fontWeight: '700', overflow: 'hidden' }, badgeDone: { backgroundColor: '#E8F5EF', color: COLORS.green },
  time: { color: COLORS.muted, marginTop: 13, marginBottom: 10 }, route: { borderLeftWidth: 2, borderLeftColor: '#B9D9F2', paddingLeft: 12, gap: 3 }, routeLabel: { color: COLORS.muted, fontSize: 10, letterSpacing: 1, fontWeight: '700', marginTop: 7 }, routeText: { color: COLORS.ink, fontSize: 15, lineHeight: 21, fontWeight: '600' }, customer: { borderTopColor: COLORS.line, borderTopWidth: 1, marginTop: 13, paddingTop: 10, gap: 3 }, customerName: { color: COLORS.ink, fontWeight: '700' }, phone: { color: COLORS.blue, marginTop: 2 }, actions: { flexDirection: 'row', gap: 9, marginTop: 13 }, action: { flex: 1 }, empty: { alignItems: 'center', backgroundColor: COLORS.white, padding: 25, borderRadius: 16, marginTop: 20 }, emptyTitle: { color: COLORS.ink, fontSize: 17, fontWeight: '700', marginBottom: 6 }, footer: { textAlign: 'center', color: COLORS.muted, fontSize: 11, marginVertical: 8, paddingHorizontal: 18 },
  mapActions: { flexDirection: 'row', gap: 22, marginTop: 12 }, mapLink: { color: COLORS.blue, fontWeight: '700', paddingVertical: 5 },
  modalBackdrop: { flex: 1, backgroundColor: '#10243A88', justifyContent: 'flex-end' }, modalCard: { backgroundColor: COLORS.white, borderTopLeftRadius: 22, borderTopRightRadius: 22, padding: 20, paddingBottom: 30, maxHeight: '75%' }, modalHeading: { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', marginBottom: 6 }, modalTitle: { color: COLORS.ink, fontSize: 20, fontWeight: '800' }, driverChoices: { marginTop: 12 }, driverChoice: { minHeight: 58, borderTopWidth: 1, borderTopColor: COLORS.line, flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', paddingVertical: 10 }, driverChoiceName: { color: COLORS.ink, fontWeight: '700' }, choose: { color: COLORS.blue, fontWeight: '700' }, emptyNote: { color: COLORS.muted, paddingVertical: 20 },
  createSheet: { maxHeight: '94%', minHeight: '80%', paddingBottom: 12 }, createForm: { flexShrink: 1, marginTop: 8 }, createFormContent: { paddingBottom: 14 }, createActions: { flexDirection: 'row', gap: 10, paddingTop: 12, borderTopWidth: 1, borderTopColor: COLORS.line }, formLabel: { color: COLORS.ink, fontWeight: '700', fontSize: 13, marginTop: 15 }, formDateRow: { flexDirection: 'row', alignItems: 'center', backgroundColor: COLORS.pale, borderRadius: 12, marginTop: 6 }, formDate: { flex: 1, textAlign: 'center', color: COLORS.ink, fontWeight: '700', textTransform: 'capitalize' }, formTwoColumns: { flexDirection: 'row', gap: 12 }, formColumn: { flex: 1 }, notesInput: { minHeight: 80, textAlignVertical: 'top' }, repeatToggle: { marginTop: 16, padding: 12, borderRadius: 10, backgroundColor: COLORS.pale }, repeatToggleText: { color: COLORS.ink, fontWeight: '700' }, driverPills: { flexDirection: 'row', flexWrap: 'wrap', gap: 7, marginTop: 8 }, driverPill: { borderRadius: 18, borderWidth: 1, borderColor: COLORS.line, paddingHorizontal: 12, paddingVertical: 8, backgroundColor: COLORS.white }, driverPillSelected: { backgroundColor: '#E9F3FC', borderColor: COLORS.blue }, driverPillText: { color: COLORS.ink, fontSize: 12 }, driverPillTextSelected: { color: COLORS.blue, fontWeight: '700' },
  addressField: { marginTop: 2 }, inputSelected: { borderColor: COLORS.green }, addressSelected: { color: COLORS.green, fontSize: 12, marginTop: 5 }, addressHint: { color: COLORS.muted, fontSize: 12, marginTop: 5 }, addressLoading: { marginTop: 8, alignSelf: 'flex-start' }, suggestions: { backgroundColor: COLORS.white, borderWidth: 1, borderColor: COLORS.line, borderRadius: 10, marginTop: 7, overflow: 'hidden' }, suggestion: { paddingHorizontal: 12, paddingVertical: 10, borderTopWidth: 1, borderTopColor: COLORS.line }, suggestionFirst: { borderTopWidth: 0 }, suggestionLabel: { color: COLORS.ink, fontWeight: '600' }, suggestionMeta: { color: COLORS.muted, fontSize: 11, marginTop: 3 }, addressError: { color: COLORS.red, fontSize: 12, marginTop: 7, lineHeight: 17 },
  departureCheck: { borderTopWidth: 1, borderTopColor: COLORS.line, marginTop: 12, paddingTop: 10, gap: 8 }, departureWarning: { color: COLORS.red, fontWeight: '700' }, pushGate: { flex: 1, justifyContent: 'center', padding: 26, gap: 14 }, pushGateIcon: { fontSize: 42, textAlign: 'center' },
});
