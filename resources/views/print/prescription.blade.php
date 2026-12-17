<!DOCTYPE html>
<html lang="it">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Menu {{ $snap['menu']['code'] }} – {{ $patient->last_name }}</title>
<style>
    @page { size: A4; margin: 14mm; }
    body { font-family: system-ui, Arial, sans-serif; color: #0f172a; font-size: 12pt; margin: 0 auto; max-width: 190mm; padding: 12px; }
    h1 { font-size: 18pt; margin: 0 0 4px; }
    .meta { color: #334155; font-size: 10pt; margin-bottom: 12px; }
    .day { break-inside: avoid; border: 1px solid #cbd5e1; border-radius: 6px; padding: 8px 12px; margin-bottom: 10px; }
    .day h2 { font-size: 13pt; margin: 0 0 6px; }
    table { width: 100%; border-collapse: collapse; }
    td { padding: 2px 4px; vertical-align: top; }
    td.meal { width: 25%; font-weight: 600; }
    .note { color: #475569; font-size: 10pt; }
    .alt { padding-left: 4mm; }
    .instr { border-left: 4px solid #17604a; padding: 6px 10px; background: #f0fdf4; margin-bottom: 12px; }
    footer { font-size: 9pt; color: #64748b; margin-top: 16px; }
    .noprint { margin-bottom: 12px; }
    .head { display: flex; justify-content: space-between; gap: 12px; align-items: flex-start; }
    .qr { text-align: center; font-size: 8pt; color: #334155; width: 32mm; flex-shrink: 0; }
    .qr img { width: 28mm; height: 28mm; display: block; margin: 0 auto 2px; }
    @media print { .noprint { display: none; } }
</style>
</head>
<body>
<div class="noprint"><button onclick="window.print()" style="font-size:14pt;padding:8px 16px">Stampa / Salva PDF</button></div>
<div class="head">
<div>
<h1>{{ $snap['menu']['code'] }} — {{ $snap['menu']['name'] }}</h1>
<div class="meta">
    {{ $patient->first_name }} {{ $patient->last_name }} · versione {{ $snap['version'] }} ·
    dal {{ $p->starts_on->format('d/m/Y') }} per {{ $p->planned_days }} giorni · consegnato il {{ $p->issued_at->timezone('Europe/Rome')->format('d/m/Y') }}
</div>
</div>
<div class="qr"><img src="{{ $installQr }}" alt="QR code per installare l'app">Inquadra per installare l'app sul telefono</div>
</div>
@if($p->instructions)<div class="instr">{{ $p->instructions }}</div>@endif
@if(! empty($snap['allowances']))
<section class="day">
    <h2>Da distribuire nella giornata (limite massimo, ogni giorno)</h2>
    @foreach($snap['allowances'] as $q)
        <div>{{ $q['food'] }}: <strong>max {{ rtrim(rtrim(number_format((float) $q['quantity'], 2, ',', ''), '0'), ',') }} {{ $q['unit'] }}</strong>
            @if($q['portion_label']) ({{ rtrim(rtrim(number_format((float) $q['portions'], 2, ',', ''), '0'), ',') }} {{ $q['portion_label'] }})@endif
            <span class="note"> — da indicare a {{ collect($q['meal_keys'])->map(fn ($k) => mb_strtolower(\App\Domain\Nutrition\MealKeys::label($k)))->join(', ', ' e ') }}@if($q['note']) · {{ $q['note'] }}@endif</span>
        </div>
    @endforeach
</section>
@endif
@foreach($days as $day => $meals)
<section class="day">
    <h2>Giorno {{ $day }}</h2>
    <table>
    @foreach($meals as $label => $items)
        <tr><td class="meal">{{ $label }}</td><td>
        @foreach($items as $it)
            <div>{{ $it['food'] }}
                @if($it['mode'] === 'fixed' && $it['quantity'] !== null) <strong>{{ rtrim(rtrim(number_format((float) $it['quantity'], 2, ',', ''), '0'), ',') }} {{ $it['unit'] }}</strong>
                @elseif($it['mode'] === 'free') <em>quantità libera</em>@endif
                @if($it['note'])<span class="note"> — {{ $it['note'] }}</span>@endif
                @foreach($it['alternatives'] ?? [] as $alt)
                    <div class="alt">oppure {{ $alt['food'] }}
                        @if($alt['mode'] === 'fixed' && $alt['quantity'] !== null) <strong>{{ rtrim(rtrim(number_format((float) $alt['quantity'], 2, ',', ''), '0'), ',') }} {{ $alt['unit'] }}</strong>
                        @elseif($alt['mode'] === 'free') <em>quantità libera</em>@endif
                        @if(! empty($alt['note']))<span class="note"> — {{ $alt['note'] }}</span>@endif
                    </div>
                @endforeach
            </div>
        @endforeach
        </td></tr>
    @endforeach
    </table>
</section>
@endforeach
<footer>Documento n. {{ $p->public_id }} · generato dallo snapshot della prescrizione, immutabile rispetto a modifiche successive del catalogo.</footer>
</body>
</html>
