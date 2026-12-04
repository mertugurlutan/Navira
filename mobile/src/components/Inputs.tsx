import React, {useState, useEffect, useRef} from 'react';
import {Pressable, Text, View, TextInput, ActivityIndicator} from 'react-native';
import {styles} from '../styles';
import {request} from '../services/api';
import type {Address, PlaceSuggestion} from '../types';
function newPlacesSession(){return `places_${Date.now()}_${Math.random().toString(36).slice(2,15)}`;}
export function Button({ label, onPress, secondary = false, disabled = false }: { label: string; onPress: () => void; secondary?: boolean; disabled?: boolean }) {
  return <Pressable accessibilityRole="button" disabled={disabled} onPress={onPress} style={({ pressed }) => [styles.button, secondary && styles.buttonSecondary, pressed && styles.pressed, disabled && styles.disabled]}>
    <Text style={[styles.buttonText, secondary && styles.buttonTextSecondary]}>{label}</Text>
  </Pressable>;
}

export function AddressPicker({ title, authToken, savedPlaces, onSelect, initial = null }: { title: string; authToken: string; savedPlaces: PlaceSuggestion[]; onSelect: (address: Address | null) => void; initial?: Address | null }) {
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
    {loading ? <ActivityIndicator style={styles.addressLoading} size="small" color="#1769AA" /> : null}
    {suggestions.length ? <View style={styles.suggestions}>{suggestions.map((place, index) => <Pressable key={place.id || place.label} onPress={() => choose(place)} style={[styles.suggestion, index === 0 && styles.suggestionFirst]}>
      <Text style={styles.suggestionLabel}>{place.name ? `${place.name} · ${place.label}` : place.label}</Text><Text style={styles.suggestionMeta}>{place.saved ? 'Firma kayıtlı noktası' : 'Adres arama sonucu'}</Text>
    </Pressable>)}</View> : null}
    {hint ? <Text style={styles.addressError}>{hint}</Text> : null}
  </View>;
}

