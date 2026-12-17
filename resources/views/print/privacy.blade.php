@php
    $blank = fn (?string $v, int $len = 22) => filled($v) ? e($v) : str_repeat('_', $len);
    $s = $studio;
    $titolare = $s['titolare'] ?: ($owner ? 'la '.$owner : null);
    $born = $patient->birth_date?->format('d/m/Y');
    $guardians = collect($patient->guardians ?? [])->filter(fn ($g) => filled($g['name'] ?? null))->values();
    $gDate = fn ($g) => filled($g['birth_date'] ?? null) ? \Illuminate\Support\Carbon::parse($g['birth_date'])->format('d/m/Y') : null;
@endphp
<!DOCTYPE html>
<html lang="it">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Informativa privacy – {{ $patient->last_name }} {{ $patient->first_name }}</title>
<style>
    @page { size: A4; margin: 20mm 18mm; }
    body { font-family: "Times New Roman", Times, serif; color: #000; font-size: 12pt; line-height: 1.4; margin: 0 auto; max-width: 174mm; padding: 12px; }
    h1 { font-size: 13pt; text-align: center; margin: 0 0 18px; }
    p { margin: 0 0 10px; text-align: justify; }
    .fill { font-weight: 600; }
    .sign { display: flex; flex-wrap: wrap; justify-content: space-between; gap: 8px 16px; margin-top: 22px; }
    .sign span { white-space: nowrap; }
    .block { break-inside: avoid; margin-top: 26px; }
    footer { font-family: system-ui, Arial, sans-serif; font-size: 8pt; color: #475569; margin-top: 30px; border-top: 1px solid #cbd5e1; padding-top: 4px; }
    .noprint { font-family: system-ui, Arial, sans-serif; margin-bottom: 16px; padding: 10px 12px; background: #f1f5f9; border-radius: 6px; font-size: 11pt; }
    .noprint ul { margin: 6px 0 0 18px; padding: 0; }
    @media print { .noprint { display: none; } body { padding: 0; } }
</style>
</head>
<body>
<div class="noprint">
    <button onclick="window.print()" style="font-size:14pt;padding:8px 16px">Stampa</button>
    Fai firmare il foglio, poi caricane la foto o la scansione nella scheda Documenti → «Registra la firma».
    @php
        $missing = array_filter([
            ! $patient->birth_place ? 'luogo di nascita del paziente (scheda Profilo)' : null,
            ! $patient->birth_date ? 'data di nascita del paziente (scheda Profilo)' : null,
            ! $titolare ? 'titolare del trattamento (Altro → Dati dello studio)' : null,
            ! $s['citta'] || ! $s['via'] ? 'indirizzo dello studio (Altro → Dati dello studio)' : null,
            $minor && ! $guardians ? 'genitori o tutori del minore (scheda Profilo)' : null,
        ]);
    @endphp
    @if($missing)
        <div style="margin-top:6px;color:#92400e">Righe da completare a mano perché mancano:<ul>@foreach($missing as $m)<li>{{ $m }}</li>@endforeach</ul></div>
    @endif
</div>

<h1>Informativa ai sensi dell’art. 13 Regolamento UE 679/2016</h1>

<p>Gentile Signore/a,</p>
<p>ai sensi dell’art. 13 del Regolamento UE 679/16, in relazione ai dati personali che La riguardano e che saranno oggetto del trattamento, La informo di quanto segue.</p>
<p>1. I dati sensibili da Lei forniti verranno trattati secondo i principi di liceità, correttezza, adeguatezza ed in generale nei limiti di quanto previsto dal Regolamento per le finalità di <span class="fill">{!! $blank($s['finalita']) !!}</span> connesse all’assolvimento dell’incarico professionale da Lei conferito;</p>
<p>2. Il trattamento sarà effettuato sia manualmente che avvalendosi di strumenti elettronici;</p>
<p>3. Il conferimento dei dati è obbligatorio per potere assolvere all’incarico conferito per le finalità di cui al punto 1 e l'eventuale rifiuto a fornire tali dati comporta l’impossibilità di dare esecuzione al contratto e quindi l’impossibilità di fornirLe la prestazione sanitaria richiesta e la relativa assistenza.</p>
<p>4. I dati in nessun caso saranno oggetto di diffusione e saranno comunicati esclusivamente a soggetti autorizzati ed al professionista esterno che, in qualità di responsabile del trattamento, cura la contabilità dello Studio. In quest’ultimo caso i dati comunicati saranno quelli strettamente necessari per assolvere agli obblighi contabili e fiscali;</p>
@php $n = 5; @endphp
@if($s['tessera_sanitaria'])
<p>{{ $n++ }}. Le fatture relative alle prestazioni sanitarie rese, verranno inviate al Sistema Tessera Sanitaria per la predisposizione del Suo Modello 730 precompilato. Qualora volesse opporsi a tale invio, potrà comunicarlo oralmente al Titolare stesso, il quale provvederà ad annotare l’opposizione sulla Sua fattura.</p>
@endif
<p>{{ $n++ }}. Il titolare del trattamento è <span class="fill">{!! $blank($titolare, 26) !!}</span>, con studio in <span class="fill">{!! $blank($s['citta']) !!}</span>, via <span class="fill">{!! $blank($s['via']) !!}</span> n. <span class="fill">{!! $blank($s['civico'], 4) !!}</span>;</p>
<p>{{ $n++ }}. In ogni momento potrà esercitare i Suoi diritti nei confronti del titolare del trattamento, quali il diritto di accesso ai dati personali e la rettifica o la cancellazione degli stessi o la limitazione del trattamento che La riguardano o il diritto di opporsi al loro trattamento, oltre al diritto alla portabilità dei dati; ed in generale tutti i diritti previsti dal Regolamento.</p>
<p>{{ $n++ }}. Al fine di tutelare i diritti di cui al punto precedente, potrà proporre reclamo all’Autorità Garante per la Protezione dei dati personali;</p>
<p>{{ $n++ }}. I Suoi dati verranno conservati per il tempo necessario per il raggiungimento delle finalità di cui al punto 1 ed in ogni caso, per assolvere agli obblighi imposti dalle normative sanitarie.</p>
<p>{{ $n++ }}. Il consenso prestato con la sottoscrizione del presente modulo è in ogni momento revocabile. L’esercizio del diritto di revoca non pregiudica le prestazioni già rese;</p>

@if(! $minor)
<div class="block">
    <p>{{ $patient->sex === 'F' ? 'La sottoscritta' : 'Il sottoscritto' }} <span class="fill">{{ $patient->first_name }} {{ $patient->last_name }}</span>,
        {{ $patient->sex === 'F' ? 'nata' : 'nato' }} a <span class="fill">{!! $blank($patient->birth_place, 16) !!}</span> il <span class="fill">{!! $blank($born, 12) !!}</span>@if($patient->tax_code), codice fiscale <span class="fill">{{ strtoupper($patient->tax_code) }}</span>@endif,
        dopo avere letto la superiore informativa, dà il consenso al trattamento dei dati che {{ $patient->sex === 'F' ? 'la' : 'lo' }} riguardano per le finalità ivi indicate.</p>
    <div class="sign"><span>Data <span class="fill">{{ now()->timezone('Europe/Rome')->format('d/m/Y') }}</span></span><span>Firma leggibile ____________________________________</span></div>
</div>
@else
<div class="block">
    <p>I sottoscritti</p>
    @foreach([0, 1] as $k)
        @php $g = $guardians[$k] ?? null; @endphp
        <p><span class="fill">{!! $blank($g['name'] ?? null, 36) !!}</span>, nato/a a <span class="fill">{!! $blank($g['birth_place'] ?? null, 16) !!}</span> il <span class="fill">{!! $blank($g ? $gDate($g) : null, 12) !!}</span></p>
    @endforeach
    <p>esercenti la responsabilità genitoriale {{ $patient->sex === 'F' ? 'della minore' : 'del minore' }}
        <span class="fill">{{ $patient->first_name }} {{ $patient->last_name }}</span>, {{ $patient->sex === 'F' ? 'nata' : 'nato' }} a <span class="fill">{!! $blank($patient->birth_place, 16) !!}</span> il <span class="fill">{!! $blank($born, 12) !!}</span>@if($patient->tax_code), codice fiscale <span class="fill">{{ strtoupper($patient->tax_code) }}</span>@endif,
        dopo avere letto la superiore informativa, danno il consenso al trattamento dei dati che {{ $patient->sex === 'F' ? 'la' : 'lo' }} riguardano per le finalità ivi indicate.</p>
    <div class="sign"><span>Data <span class="fill">{{ now()->timezone('Europe/Rome')->format('d/m/Y') }}</span></span><span>Firma leggibile ____________________________________</span></div>
    <div class="sign"><span>Data <span class="fill">{{ now()->timezone('Europe/Rome')->format('d/m/Y') }}</span></span><span>Firma leggibile ____________________________________</span></div>
</div>
@endif

<footer>{{ $version?->title ?? 'Informativa privacy' }} v{{ $version?->version ?? '—' }} · rif. paziente {{ $patient->public_id }} · stampato il {{ now()->timezone('Europe/Rome')->format('d/m/Y') }}</footer>
</body>
</html>
