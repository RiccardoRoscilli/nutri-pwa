<?php

// Valori di riserva per i dati dello studio. Di norma li compila la professionista nell'app (Altro → Dati dello studio);
// questi valgono solo per i campi lasciati vuoti. Se un dato manca del tutto, nel documento resta la riga da compilare a mano.
return [
    // Con l'articolo, come si legge nella frase "Il titolare del trattamento è ...", es. "la Dott.ssa Maria Rossi".
    'titolare' => env('STUDIO_TITOLARE'),
    // Iscrizione all'Albo, es. "Ordine dei Biologi del Lazio e dell'Abruzzo, sez. A n. AA_000000".
    'albo' => env('STUDIO_ALBO'),
    'citta' => env('STUDIO_CITTA'),
    'via' => env('STUDIO_VIA'),
    'civico' => env('STUDIO_CIVICO'),
    // Finalità del trattamento (punto 1 dell'informativa).
    'finalita' => env('STUDIO_FINALITA', 'consulenza e valutazione nutrizionale'),
    // Punto 5 (invio al Sistema Tessera Sanitaria): i biologi non soggetti all'obbligo possono ometterlo.
    'tessera_sanitaria' => (bool) env('STUDIO_TESSERA_SANITARIA', true),
    // Il testo del consenso informato è una bozza finché la professionista non lo approva nell'app.
    'consenso_approvato' => false,
];
