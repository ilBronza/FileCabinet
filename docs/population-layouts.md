# Layout di populate

La precedenza è **Form > Filecabinet corrente > configurazione generale**.
Form e Filecabinet hanno un campo nullable `population_layout`: `null` (o la
scelta **Eredita**) lascia decidere al livello successivo. Un valore esplicito
`cards` prevale anche quando il default generale è tabellare.

```php
// config/filecabinet.php dell'applicazione
'population' => [
    'layout' => 'cards',
    // Conservare anche le altre impostazioni già presenti, es. collapsible_menu.
],
```

| Valore | Visualizzazione |
| --- | --- |
| `cards` | Form di compilazione attuali, uno per dossier (default) |
| `table` | Tabella HTML con i campi compilabili nelle celle e salvataggio per dossier |
| `table_vertical` | Tabella HTML con etichette a sinistra e campi compilabili a destra |
| `dl` | Liste descrittive verticali con campi compilabili sotto alle etichette |
| `dl_horizontal` | Liste descrittive con campi compilabili a destra; impilate su mobile |

I layout riprendono le strutture di `AreaRiservata/resources/views/toReplaceWithIlBronza`
(`_dossierTable`, `_dossierVertical`, `_dossierDl`) e usano i renderer dei tipi del
pacchetto attuale, senza dipendere dalle vecchie tipologie Ecostudio.

In compilazione tutti i layout mostrano tutti i campi visibili del dossier;
`Formrow.table_show`, destinato agli indici riepilogativi, non nasconde gli input.
Si rispettano i filtri di visibilità definiti dall'applicazione sul dossier.
Le righe ripetute dello stesso campo sono tutte compilabili nella relativa cella.
Non vengono create automaticamente righe mancanti durante il rendering.

Ogni tabella contiene esclusivamente i dossier passati dal raccoglitore corrente,
senza interrogare l'elenco globale dei dossier del form. I dossier figli vengono
renderizzati ricorsivamente con le stesse regole. Il layout a schede conserva
l'ordinamento precedente; quello tabellare raggruppa le istanze dello stesso form
alla sua prima occorrenza.

I campi si compilano direttamente nelle celle, usando gli stessi FormField delle
schede: testo, numeri, date, select, booleani, campi ripetibili e upload.
Ogni dossier ha il proprio form HTML valido e il pulsante **Salva**, con action,
CSRF, metodo PUT, validazione ed eventuale `_population_version` esistenti.
Nella tabella orizzontale ciascuna riga contiene il proprio form e una tabella di
presentazione con colonne allineate alle intestazioni comuni; questo evita form
annidati o form che avvolgono illegalmente un `tr`.
Le azioni di aggiunta istanza e aggiornamento campi restano disponibili.
La creazione di un'istanza è disponibile una sola volta, accanto al titolo della
tabella, quando il form è ripetibile e l'utente può modificarlo.
La tabella ha colonne distinte per numero progressivo, archiviazione, aggiornamento
campi (quando necessario), salvataggio e annullamento. I controlli sono icone con
tooltip e nome accessibile, senza sfondo o cornice. Le celle dei controlli sono
compatte (28 px), con intestazioni a icona; le colonne di modifica compaiono solo
se consentite. Lo spazio aggiuntivo disponibile viene assegnato ai campi.
Nella tabella orizzontale le etichette compaiono una volta sola nei `th`;
le etichette accessibili degli input restano nascoste visivamente. Il caricamento
file usa un'area compatta di 120 × 30 px e i controlli «Aggiungi» dei campi
ripetibili sono piccoli e vicini al relativo campo. Gli altri layout conservano
le dimensioni originali degli upload.
L'archiviazione richiede una conferma che identifica il dossier e il suo numero.
Invia solo CSRF e metodo DELETE all'endpoint di cancellazione logica esistente;
non invia né valida gli altri campi della riga. La pagina viene ricaricata tramite
il normale redirect del controller. In Ecostudio restano conservati risposte e file.
In sola lettura si mostrano i valori e i collegamenti ai file, senza form di invio.
Le pagine di compilazione singola, modifica e PDF mantengono il proprio
rendering. In `populate` non viene inizializzata alcuna DataTable.

## Impostazione e installazione

- Generale: `filecabinet.population.layout`; configurazione assente o non valida
  usa `cards`. Un override non valido lascia decidere al livello successivo.
- Form: selettore **Visualizzazione in compilazione** nei CRUD di creazione/modifica.
- Filecabinet: **Impostazioni visualizzazione** in populate per i gestori abilitati
  alla modifica; usa il CRUD del pacchetto. Il campo è anche assegnabile da Eloquent.

Eseguire le migrazioni nell'applicazione che usa il pacchetto:

```sh
php artisan migrate
```

La migrazione `2026_11_12_000004` aggiunge solo `population_layout` nullable a
forms e filecabinets; le righe esistenti ereditano il default a schede.

Gli override applicativi di `filecabinet::dossiers.populate` devono includere il
nuovo renderer per esporre queste opzioni. Non sono richieste modifiche al tema:
i layout usano UIkit e i form del pacchetto condiviso.

## Form e categorie collassabili

Ogni form e ogni categoria hanno una freccia sulla destra dell'intestazione per
espandere o comprimere il contenuto. Il controllo è disponibile anche nei layout
tabellari e descrittivi. La chiusura di una categoria nasconde i form e le sottocategorie;
la riapertura conserva lo stato dei singoli form. I contenuti sono inizialmente
aperti e lo stato viene ricordato nella sessione del browser.

## Compilazione offline

La vista online è l’unica fonte dei componenti e del layout. `OfflinePresentation`
renderizza `filecabinet::filecabinet.populate` nello stesso contesto di route e ne
conserva l’HTML nella copia locale. Gerarchia delle categorie, navigazione,
ordinamento, FormField e sezioni collassabili provengono dalle stesse viste;
non esiste un renderer JavaScript parallelo.

Il client collega i controlli nativi a IndexedDB e ai servizi di sincronizzazione.
Gli script di invio online vengono esclusi, i comportamenti dei componenti
condivisi vengono riutilizzati. I campi conservano i propri identificativi e gli
hash di revisione; i metadati di rendering non modificano i modelli persistiti.

Il tema viene ricavato dall’head della pagina online, comprese le risorse pubbliche
locali referenziate dai CSS, oltre ai font pubblici esterni caricati tramite CORS
senza credenziali. Soltanto shell e asset pubblici entrano in Cache
Storage. HTML aziendale e risposte restano nella copia IndexedDB dell’utente.

**Aggiorna questionario** acquisisce anche modifiche al tema e alla struttura,
conservando le risposte pendenti. Le copie precedenti senza HTML nativo richiedono
un aggiornamento con connessione; dati locali ed esportazione rimangono disponibili.
