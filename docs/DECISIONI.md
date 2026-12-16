# Decisioni prese nell'MVP e lavoro residuo

## Scelte dove le specifiche erano ambigue

1. **Database di sviluppo**: SQLite per avvio rapido; le migration sono compatibili con MySQL 8
   (decimal per pesi e quantità, FK, indici, unique). In produzione usare MySQL come da specifica.
2. **Struttura del codice**: logica di dominio in `app/Domain/{Audit,FollowUp,Nutrition,PatientPortal,Devices}`;
   modelli Eloquent in `app/Models` (convenzione Laravel). Autorizzazione con Gate `manage-patient`
   (professionista titolare del paziente) invece di una Policy per risorsa: stessa regola, meno file.
3. **Inizio del nuovo menu** = data del controllo (modificabile via `next.starts_on` nell'API).
   Le occorrenze future non registrate del menu precedente vengono annullate (non cancellate).
4. **Numero modulo**: non viene mai proposto automaticamente dopo il primo (1). Lo inserisce la professionista.
5. **Date dei controlli**: devono essere strettamente successive all'ultimo controllo (no due controlli nello stesso giorno).
6. **Personalizzazione grammature**: la modifica si applica a un alimento in un pasto per tutti i giorni
   del menu in cui compare (riduce i campi da compilare). Il catalogo non viene toccato.
7. **Giorni del programma**: i giorni dello schema si ripetono ciclicamente per la durata prevista
   (es. schema di 7 giorni consegnato per 14 giorni → due cicli).
8. **Orari dei pasti predefiniti** (proposta configurabile): colazione 07:30, spuntino 10:30, pranzo 13:00,
   merenda 16:30, cena 20:00. Il paziente li modifica dal Profilo; valgono per i menu consegnati dopo.
9. **Spunta rapida su un pasto già registrato**: non registra una seconda volta; apre il dettaglio
   per correggere o annullare.
10. **Pasti futuri**: visibili in Dieta ma non registrabili prima del giorno stesso.
11. **Concorrenza** sui log dei pasti: versione ottimistica, risposta 409 se la versione è obsoleta.
12. **Invito paziente**: il link viene mostrato una sola volta alla professionista, che lo consegna.
    Manca ancora l'invio via email e quindi la verifica dell'indirizzo.
13. **Service worker scritto a mano** (`public/sw.js`) invece di Vite PWA/Workbox: le specifiche chiedono
    solo asset statici + pagina offline, e un SW sotto `/build/` non avrebbe scope `/`. Più semplice da verificare.
14. **PDF**: pagina A4 stampabile da Blade (Stampa → Salva come PDF). Il motore PDF lato server e
    l'archiviazione del PDF consegnato vanno scelti (es. Browsershot/Gotenberg) dopo prova di impaginazione.
15. **Segnalazioni del paziente** (PL, gita, ricorrenza): vengono collegate al periodo aperto e restano
   "da vedere" finché la professionista non le prende in carico. Nessuna modifica automatica della dieta.

## Fuori dall'MVP (da fare prima del go-live)

- **Contenuti del metodo**: sei menu reali, sigle, varianti, vademecum integrale, criteri di sospensione/ripresa.
- **Varianti dei menu** e motore di regole (fase 6): tabella prevista ma non implementata.
- **Web Push**: preferenze, opt-in su gesto e registrazione subscription ci sono; mancano chiavi VAPID,
  scheduler/coda di invio (`ScheduleReminders`, `SendDueReminder`) e libreria Web Push.
- **Withings**: `ScaleProviderInterface` e `WithingsProvider` candidati (OAuth con state monouso, scope
  `user.metrics`, conversione value×10^unit in decimale) **non collaudati**; mancano refresh con lock,
  webhook, job di import e riconciliazione. Il pulsante resta disattivato senza `WITHINGS_CLIENT_ID/SECRET`.
- **Clinica**: curve glicemiche/insulinemiche, allegati in storage privato con verifica MIME e antivirus.
- **Segreteria / amministratore tecnico**: ruoli non ancora presenti.
- **Inversione pranzo/cena** come scambio esplicito.
- **Verifica email**, recupero password, timeout di inattività configurabile.
- **Privacy/GDPR**: basi giuridiche, informative definitive, retention, DPIA, cifratura a riposo del DB e backup.
- **E2E Playwright** nel repository e test su iOS/Android reali (provati qui solo Chrome desktop a 360/390/1280 px).
