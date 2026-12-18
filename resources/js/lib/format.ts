// Interfaccia italiana: date Europe/Rome, virgola decimale in visualizzazione.
const TZ = 'Europe/Rome';

export function fmtDate(iso: string | null | undefined, opts: Intl.DateTimeFormatOptions = { day: '2-digit', month: '2-digit', year: 'numeric' }): string {
    if (!iso) return '—';
    // Le date "YYYY-MM-DD" sono date locali: non vanno convertite di fuso.
    const d = /^\d{4}-\d{2}-\d{2}$/.test(iso) ? new Date(iso + 'T12:00:00') : new Date(iso);
    return new Intl.DateTimeFormat('it-IT', { timeZone: /^\d{4}-\d{2}-\d{2}$/.test(iso) ? undefined : TZ, ...opts }).format(d);
}

export function fmtLongDate(iso: string): string {
    return fmtDate(iso, { weekday: 'long', day: 'numeric', month: 'long' });
}

export function fmtTime(iso: string | null | undefined): string {
    if (!iso) return '';
    return new Intl.DateTimeFormat('it-IT', { timeZone: TZ, hour: '2-digit', minute: '2-digit' }).format(new Date(iso));
}

export function fmtNum(v: string | number | null | undefined, decimals = 1): string {
    if (v === null || v === undefined || v === '') return '—';
    const n = typeof v === 'number' ? v : Number(v);
    if (Number.isNaN(n)) return String(v);
    return n.toLocaleString('it-IT', { minimumFractionDigits: decimals, maximumFractionDigits: decimals });
}

export function fmtDelta(v: string | null | undefined, unit = 'kg', decimals = 1): string {
    if (v === null || v === undefined) return '—';
    const n = Number(v);
    const sign = n > 0 ? '+' : n < 0 ? '−' : '±';
    return `${sign}${fmtNum(Math.abs(n), decimals)} ${unit}`.trim();
}

export function fmtQty(q: string | null, unit: string | null, mode?: string | null): string {
    if (mode === 'free') return 'quantità libera';
    if (mode === 'text' || q === null) return '';
    const n = Number(q);
    return `${n.toLocaleString('it-IT', { maximumFractionDigits: 2 })} ${unit ?? ''}`.trim();
}

export function addDays(iso: string, n: number): string {
    const d = new Date(iso + 'T12:00:00Z');
    d.setUTCDate(d.getUTCDate() + n);
    return d.toISOString().slice(0, 10);
}

export function uuid(): string {
    return crypto.randomUUID ? crypto.randomUUID() : String(Date.now()) + Math.random().toString(16).slice(2);
}

export const KIND_LABELS: Record<string, string> = {
    module: 'Modulo', off_program: 'Fuori programma', subsequent: 'Programma successivo',
};
export const EVENT_LABELS: Record<string, string> = {
    pl: 'Pasto libero (PL)', gita: 'Gita', ricorrenza: 'Ricorrenza', altro: 'Altro',
};
export const COMPARISON_LABELS: Record<string, string> = {
    pending: 'Da valutare', included: 'Incluso nel confronto', excluded: 'Escluso dal confronto',
};
export const MEAL_LABELS: Record<string, string> = {
    colazione: 'Colazione', spuntino: 'Spuntino', pranzo: 'Pranzo', merenda: 'Merenda', cena: 'Cena',
};

export const MEAL_STATUS_LABELS: Record<string, string> = {
    pending: 'Da registrare', followed: 'Rispettato', modified: 'Modificato', skipped: 'Saltato',
};
export const SOURCE_LABELS: Record<string, string> = {
    studio: 'Studio', home_manual: 'Casa (manuale)', home_device: 'Bilancia connessa',
};
