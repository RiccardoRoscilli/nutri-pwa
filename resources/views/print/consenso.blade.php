@php
    // Riga da compilare a mano quando il dato manca.
    $blank = fn (?string $v, int $len = 22) => filled($v) ? e($v) : str_repeat('_', $len);
    $s = $studio;
    $born = $patient->birth_date?->format('d/m/Y');
    $f = $patient->sex === 'F';
    $address = $s['citta'] ? e($s['citta']).($s['via'] ? ', via '.e($s['via']).($s['civico'] ? ' n. '.e($s['civico']) : '') : '') : null;
@endphp
<!DOCTYPE html>
<html lang="it">
<head>
<meta charset="utf-8">
<title>Consenso informato – {{ $patient->last_name }} {{ $patient->first_name }}</title>
<style>
    @page { size: A4; margin: 15mm 18mm 16mm; }
    body { font-family: "Times New Roman", Times, serif; color: #000; font-size: 10.5pt; line-height: 1.28; margin: 0; }
    h1 { font-size: 12.5pt; text-align: center; margin: 0 0 4px; }
    .sub { text-align: center; font-size: 9.5pt; margin: 0 0 10px; }
    h2 { font-size: 10.5pt; margin: 8px 0 3px; }
    p { margin: 0 0 5px; text-align: justify; }
    ul { margin: 0 0 5px 0; padding-left: 16px; }
    li { margin-bottom: 1px; text-align: justify; }
    .fill { font-weight: bold; }
    .box { border: 0.6pt solid #000; padding: 5px 8px; margin-bottom: 8px; }
    .draft { border: 1.2pt solid #b45309; color: #92400e; font-family: Helvetica, Arial, sans-serif; font-size: 9pt; padding: 5px 8px; margin-bottom: 10px; text-align: center; }
    .block { page-break-inside: avoid; margin-top: 12px; }
    table.sign { width: 100%; margin-top: 14px; border-collapse: collapse; }
    table.sign td { padding: 0; vertical-align: bottom; }
    .footer { position: fixed; bottom: -10mm; left: 0; right: 0; font-family: Helvetica, Arial, sans-serif; font-size: 7.5pt; color: #475569; border-top: 0.5pt solid #94a3b8; padding-top: 2px; }
</style>
</head>
<body>
<div class="footer">{{ $version?->title ?? 'Consenso informato' }} v{{ $version?->version ?? '—' }}{{ $approved ? '' : ' (bozza)' }} · rif. {{ $patient->public_id }} · {{ $today }}</div>

@unless($approved)
<div class="draft">BOZZA DA VALIDARE — testo non ancora approvato dalla professionista. Non usare con i pazienti prima dell'approvazione (Altro, Dati dello studio).</div>
@endunless

<h1>Consenso informato alla consulenza nutrizionale</h1>
<p class="sub">ai sensi della Legge 22 dicembre 2017, n. 219</p>

<div class="box">
    Professionista: <span class="fill">{!! $blank($professionista, 30) !!}</span>, Biologo nutrizionista<br>
    Iscrizione all’Albo: <span class="fill">{!! $blank($s['albo'], 40) !!}</span><br>
    Studio: <span class="fill">{!! $address ?? str_repeat('_', 40) !!}</span>
</div>

<h2>1. In che cosa consiste la prestazione</h2>
<p>La consulenza nutrizionale comprende:</p>
<ul>
    <li>un colloquio iniziale sulle abitudini alimentari, sullo stile di vita e sulle condizioni di salute riferite dal paziente o documentate da referti già in suo possesso;</li>
    <li>la rilevazione di misure antropometriche (ad esempio peso, altezza, circonferenze), con metodi non invasivi;</li>
    <li>l’elaborazione di un piano alimentare personalizzato, con eventuali alternative autorizzate e indicazioni pratiche;</li>
    <li>controlli periodici per verificare l’andamento e adattare il piano;</li>
    <li>se attivato, l’uso dell’applicazione dello studio per consultare il piano e registrare pasti, peso e altre informazioni utili al percorso.</li>
</ul>

<h2>2. Limiti della prestazione</h2>
<p>Il biologo nutrizionista non formula diagnosi e non prescrive farmaci. In presenza di patologie, il piano alimentare è elaborato sulla base della diagnosi e delle indicazioni del medico, che il paziente si impegna a fornire. La consulenza nutrizionale non sostituisce visite, esami o terapie mediche, e non va interrotta alcuna cura in corso senza il parere del proprio medico.</p>

<h2>3. Benefici attesi e possibili disagi</h2>
<p>L’obiettivo è migliorare le abitudini alimentari e lo stato nutrizionale secondo gli obiettivi concordati. I risultati dipendono anche dall’adesione al piano e da fattori individuali, e per questo non possono essere garantiti. Il cambiamento delle abitudini può comportare disagi transitori (ad esempio senso di fame, variazioni della regolarità intestinale o dell’energia), che vanno riferiti alla professionista.</p>

<h2>4. Impegni del paziente</h2>
<p>Il paziente si impegna a fornire informazioni veritiere e complete, in particolare su patologie, farmaci e integratori assunti, allergie e intolleranze alimentari, eventuale gravidanza o allattamento, e a comunicare tempestivamente ogni variazione. Si impegna inoltre a informare il proprio medico curante del percorso nutrizionale, se in terapia.</p>

<h2>5. Libertà di scelta</h2>
<p>Il paziente può chiedere chiarimenti in ogni momento, rifiutare singole indicazioni, interrompere il percorso e revocare il presente consenso, senza che ciò pregiudichi le prestazioni già ricevute. Il trattamento dei dati personali è regolato dall’informativa privacy consegnata separatamente.</p>

@if(! $minor)
<div class="block">
    <p>{{ $f ? 'La sottoscritta' : 'Il sottoscritto' }} <span class="fill">{{ $patient->first_name }} {{ $patient->last_name }}</span>,
        {{ $f ? 'nata' : 'nato' }} a <span class="fill">{!! $blank($patient->birth_place, 16) !!}</span> il <span class="fill">{!! $blank($born, 12) !!}</span>@if($patient->tax_code), codice fiscale <span class="fill">{{ strtoupper($patient->tax_code) }}</span>@endif,
        dichiara di aver letto e compreso quanto sopra, di aver potuto porre domande e di aver ricevuto risposte chiare, e acconsente alla prestazione di consulenza nutrizionale.</p>
    <table class="sign"><tr><td>Data <span class="fill">{{ $today }}</span></td><td style="text-align:right">Firma leggibile ________________________________</td></tr></table>
</div>
@else
<div class="block">
    <p>I sottoscritti</p>
    @foreach([0, 1] as $k)
        @php $g = $guardians[$k] ?? null; @endphp
        <p><span class="fill">{!! $blank($g['name'] ?? null, 36) !!}</span>, nato/a a <span class="fill">{!! $blank($g['birth_place'] ?? null, 16) !!}</span> il <span class="fill">{!! $blank($g['birth_date_it'] ?? null, 12) !!}</span></p>
    @endforeach
    <p>esercenti la responsabilità genitoriale {{ $f ? 'della minore' : 'del minore' }}
        <span class="fill">{{ $patient->first_name }} {{ $patient->last_name }}</span>, {{ $f ? 'nata' : 'nato' }} a <span class="fill">{!! $blank($patient->birth_place, 16) !!}</span> il <span class="fill">{!! $blank($born, 12) !!}</span>@if($patient->tax_code), codice fiscale <span class="fill">{{ strtoupper($patient->tax_code) }}</span>@endif,
        dichiarano di aver letto e compreso quanto sopra, di aver potuto porre domande e di aver ricevuto risposte chiare, e acconsentono alla prestazione di consulenza nutrizionale. {{ $f ? 'La minore è stata informata' : 'Il minore è stato informato' }} in modo adeguato alla sua età.</p>
    <table class="sign"><tr><td>Data <span class="fill">{{ $today }}</span></td><td style="text-align:right">Firma leggibile ________________________________</td></tr></table>
    <table class="sign"><tr><td>Data <span class="fill">{{ $today }}</span></td><td style="text-align:right">Firma leggibile ________________________________</td></tr></table>
</div>
@endif
</body>
</html>
