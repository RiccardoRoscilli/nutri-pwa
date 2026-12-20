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
16. **Alternative autorizzate** (es. Pesce 150 g oppure Pollo 150 g): definite per singolo alimento nel menu
   del catalogo (tabella `menu_item_alternatives`, quantità fissa o libera); "Applica a tutti i giorni" le copia
   sullo stesso alimento dello stesso pasto negli altri giorni. Al Nuovo controllo la professionista
   può, per il paziente, sostituire l'alimento principale, togliere alternative (allergie, intolleranze) o
   aggiungerne; tutto finisce nello snapshot della prescrizione, il catalogo non cambia. Il paziente indica
   l'alternativa scelta e il pasto resta "Rispettato"; la spunta rapida senza scelta vale come alimento principale.
   Una sostituzione non autorizzata resta una variazione "Sostituito". Le quantità equivalenti le decide la
   professionista (nessun calcolo automatico). Il riepilogo per periodo mostra quante volte è stata scelta
   ciascuna alternativa. Non ancora gestite le alternative di gruppo (es. "pasta + parmigiano" ↔ "riso + verdure").

17. **Elenco alimenti** (Menu → Alimenti): nomi suggeriti nell'editor e unità predefinita. Si può aggiungere,
   rinominare, unire i doppioni (i menu passano all'alimento scelto; le alternative diventate ridondanti si tolgono)
   ed eliminare solo se non usato. Il nuovo nome compare anche nelle versioni pubblicate, che leggono l'alimento
   dal catalogo; le prescrizioni no, perché ne conservano una copia.

18. **Quote giornaliere** (es. Olio extravergine max 10 g = 3 cucchiaini): sezione "Da distribuire nella giornata"
   del menu, uguale per tutti i giorni, con **limite massimo** (non un obiettivo) e misura pratica facoltativa.
   La professionista sceglie in quali pasti il paziente indica quanto ha usato (predefiniti pranzo e cena) e può
   personalizzare il limite al Nuovo controllo. Nel portale la dichiarazione è **obbligatoria** quando si registra
   uno di quei pasti come consumato (anche 0): la spunta rapida apre il dettaglio; un pasto saltato non la chiede.
   La card "Da distribuire nella giornata" mostra il totale rispetto al limite e avvisa se lo si supera. Il riepilogo
   del periodo conta i giorni completi entro il limite / oltre e la media (anche in grammi). Nessun calcolo
   calorico: le specifiche vietano formule non fornite dalla professionista.
19. **QR code in stampa**: porta alla pagina pubblica `/installa`, con le istruzioni per installare la PWA (pulsante
   "Installa" dove il browser lo consente, istruzioni per Safari su iPhone). Il QR è generato in locale
   (`chillerlan/php-qrcode`, SVG) e punta a `APP_URL`: in produzione deve essere l'indirizzo pubblico.
20. **Lettura automatica dei referti** (scheda Esami → Nuovo referto): il PDF o la foto viene inviato a Google Gemini,
   che restituisce data, laboratorio e, per ogni esame, valore, unità e intervallo come scritti. L'app abbina i valori
   all'elenco esami e precompila il modulo; non salva nulla finché la professionista non controlla e salva. Le unità
   diverse da quella abituale sono evidenziate e mai convertite; gli esami fuori elenco sono mostrati a parte. Il file
   non viene conservato. Senza `GEMINI_API_KEY` il caricamento non compare.
   **Da risolvere prima di usarlo con referti reali**: la scelta della professionista è il servizio gratuito, come in
   menu-qr. I termini dell'API Gemini (in vigore dal 23/03/2026) vietano il servizio gratuito per app offerte a utenti
   nell'UE e chiedono di non inviargli dati personali o sensibili, perché Google può usarli per migliorare i prodotti
   e farli leggere a revisori umani. I referti sono dati sanitari (art. 9 GDPR). Con fatturazione attiva sul progetto
   Google Cloud i contenuti non vengono usati per i prodotti: serve comunque l'accordo sul trattamento dei dati e
   l'indicazione nell'informativa ai pazienti.
21. **Informativa privacy e consenso informato** (scheda Documenti): sono due documenti distinti, come chiedono le
   specifiche (§5, §9: il consenso clinico non coincide con la base giuridica privacy). Ognuno risulta "firmato" solo
   con una registrazione in modalità "Firma"; la semplice consegna non basta. Alla registrazione si può allegare la
   copia firmata (PDF o foto, max 15 MB, tipo verificato sul contenuto): resta nello storage privato con nome casuale
   e impronta SHA-256, si apre solo dalla scheda con autorizzazione, `Cache-Control: no-store` e registro degli accessi.
   Se manca una delle due firme, la testata della scheda lo segnala. I testi dei due documenti sono segnaposto da
   sostituire con quelli definitivi. Manca ancora la scansione antivirus degli allegati richiesta dalle specifiche:
   da aggiungere prima del go-live (es. ClamAV sul server).
22. **Informativa privacy da firmare** (Documenti → «Scarica PDF da firmare»): PDF generato sul server con dompdf
   (`barryvdh/laravel-dompdf`, nessun servizio esterno) dal modello fornito dalla cliente
   (art. 13 GDPR), già compilato con nome, luogo e data di nascita, codice fiscale e data di oggi, e con i dati dello
   studio compilati dalla professionista in Altro → Dati dello studio (salvati sul suo utente; `config/studio.php` dà
   solo i valori di riserva; senza titolare si usa il nome della professionista). Le note a
   piè di pagina del modello sono istruzioni per la professionista e non vengono stampate. Il punto sull'invio al
   Sistema Tessera Sanitaria si toglie dalla stessa pagina. Per i minori di 18 anni compare il blocco per i genitori:
   nell'anagrafica, se il paziente è minorenne, si compilano fino a due genitori o tutori (nome, luogo e data di
   nascita), che finiscono nel documento insieme ai dati del minore. Per i maggiorenni non vengono conservati. I dati mancanti restano come riga da compilare a mano e sono
   elencati nella scheda Documenti, sotto lo stato dei consensi. L'anagrafica ha ora il campo «Luogo di nascita».
23. **Consenso informato alla consulenza nutrizionale** (Documenti → «Scarica PDF da firmare»): l'Ordine dei Biologi
   non pubblica un modello ufficiale (FNOB pubblica l'informativa privacy; il vademecum ONB contiene solo un consenso
   ai dati basato sul D.Lgs. 196/03, superato). Il testo dell'app è una bozza scritta per la prestazione (L. 219/2017):
   cosa comprende, limiti del biologo nutrizionista (niente diagnosi né farmaci, non sostituisce le cure mediche),
   benefici e possibili disagi, impegni del paziente (patologie, farmaci, allergie), libertà di rifiutare o
   interrompere; blocco per i genitori dei minori. Finché la professionista non lo approva in Altro → Dati dello
   studio, il PDF riporta «Bozza da validare» e la scheda Documenti lo segnala. Intestazione con professionista,
   iscrizione all'Albo (nuovo campo dello studio) e indirizzo. **Va fatto validare** (professionista ed eventuale
   consulente legale) prima dell'uso.
24. **Più nutrizionisti, ciascuno con il proprio catalogo**: menu e alimenti hanno un proprietario (`owner_id`);
   ogni professionista vede, modifica, pubblica e consegna solo i propri, e sigle e nomi degli alimenti sono unici
   per professionista (due nutrizionisti possono avere entrambi «M1» o «Pesce»). I pazienti erano già separati.
   Restano in comune solo l'elenco degli esami di laboratorio e i modelli dei documenti (informativa, consenso).
   I dati esistenti sono passati al primo professionista. Non c'è registrazione libera: i nuovi professionisti si
   creano dal server con `php artisan professionista:crea email --nome="Dott.ssa …"` (password digitata, min. 12
   caratteri) e partono con catalogo vuoto.

## Fuori dall'MVP (da fare prima del go-live)

- **Contenuti del metodo**: sei menu reali, sigle, varianti, vademecum integrale, criteri di sospensione/ripresa.
- **Varianti dei menu** di gruppo e motore di regole (fase 6): ci sono solo le alternative per singolo alimento (punto 16).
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
