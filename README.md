# Nutri — PWA nutrizionale (MVP)

Monolite Laravel 13 + Vue 3 + TypeScript + Inertia + Tailwind 4, costruito sulle
*Specifiche funzionali e tecniche della PWA v2.0*. Interfaccia in italiano, mobile-first (360 px),
date Europe/Rome e virgola decimale.

> Tutti i dati e i menu inclusi sono **sintetici**. I sei moduli reali, le sigle, le varianti e il
> vademecum vanno acquisiti e validati dalla professionista prima dell'uso clinico.

## Avvio in locale

Requisiti: PHP 8.3+, Composer, Node 20+.

```bash
composer install
npm install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite          # in sviluppo SQLite; in produzione MySQL 8+
php artisan migrate --seed
npm run build                           # oppure: npm run dev
php artisan serve
```

Account di prova creati dal seeder (solo ambiente locale):

| Ruolo          | Email                   | Password          |
|----------------|-------------------------|-------------------|
| Professionista | `pro@example.test`      | `password-demo-1` |
| Paziente       | `paziente@example.test` | `password-demo-1` |

Nuovo professionista (catalogo menu e alimenti propri, vuoto):

```bash
php artisan professionista:crea maria.rossi@esempio.it --nome="Dott.ssa Maria Rossi"
```

Test: `php artisan test` (48 test feature/unit). Type-check: `npx vue-tsc --noEmit`.

## Cosa c'è nell'MVP

**Area professionista**
- Login con rate limit, MFA TOTP facoltativa (Sicurezza → attiva), ruoli professionista/paziente.
- Pazienti: ricerca paginata, anagrafica, profilo clinico versionato, terapie.
- Scheda a tab: Controlli / Profilo / Esami / Documenti / Portale.
- **Nuovo controllo** (flusso del §3): data e peso → menu appena concluso con anteprima del delta →
  eventi del periodo (PL, gita, altro) → menu da consegnare / fuori programma / controllo finale →
  personalizzazione grammature → riepilogo → salvataggio in un'unica transazione idempotente.
- Delta calcolati sul server in decimale, attribuiti al periodo concluso; delta complessivo separato.
- Correzione retroattiva del peso con motivo, audit e ricalcolo automatico.
- Valutazione del confronto per periodo (da valutare / incluso / escluso + motivazione e autore).
- Riepilogo aderenza per periodo (§12.1) con denominatori visibili e N/D.
- Esami: referti con valori mancanti mai trasformati in zero, unità originali, tabella di confronto.
- Catalogo menu: sigle, categorie, flag "primo modulo comune", versioni bozza → pubblicata → archiviata,
  editor per giorno/pasto, duplicazione schemi. Le prescrizioni sono snapshot immutabili.
- Stampa A4 del menu consegnato (Stampa → Salva come PDF) con identificativo documento.
- Vademecum/informative: registrazione di consegna e spiegazione per versione.
- Portale: invito monouso a scadenza (7 gg), revoca accesso e sessioni, obiettivo idrico e giorni di
  pesata con decorrenza, segnalazioni del paziente da prendere in carico.

**Portale paziente** (Oggi, Dieta, Progressi, Profilo)
- Oggi: data, modulo e giorno del programma, anello obiettivi, idratazione (+250/+500/libera/annulla),
  card pasti con espansione e **spunta separata** che registra subito "Rispettato", dettaglio con
  "come prescritto / diversamente (variazioni strutturate) / saltato", annullamento con storico,
  bilancia (ultimo peso con fonte, peso studio distinto, inserimento manuale).
- Dieta: calendario per giorno, giorni futuri in sola lettura, messaggio esplicito se non c'è dieta.
- Progressi: grafico pesi con fonte distinta (forma + colore + legenda), riepilogo 7 giorni.
- Profilo: installazione (Android/iOS), centro notifiche interno, preferenze promemoria per categoria
  con fascia di silenzio e fuso, orari dei pasti, collegamento bilancia, menu consegnati.

**PWA e sicurezza**
- Manifest, icone 192/512/maskable, service worker che mette in cache solo asset statici e la pagina
  offline; nessun dato sanitario in cache, IndexedDB o localStorage.
- Offline: banner e salvataggi bloccati. Aggiornamento del SW solo su conferma se ci sono modifiche
  non salvate.
- `Cache-Control: no-store` su tutte le pagine, CSRF, policy per paziente/professionista, audit log
  di accessi, modifiche, stampe.

Le scelte prese dove le specifiche erano ambigue e ciò che resta fuori dall'MVP sono in
[`docs/DECISIONI.md`](docs/DECISIONI.md).
