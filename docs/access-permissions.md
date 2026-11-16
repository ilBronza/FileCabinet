# Permessi gerarchici

FileCabinet usa la tabella generica `accountmanager_model_role_actions` di AccountManager, con tre azioni indipendenti: `read`, `write`, `delete`. Prima dell'utilizzo eseguire nell'applicazione ospite la migration AccountManager `2026_11_16_000001_create_accountmanager_model_role_actions_table.php` tramite `php artisan migrate`. Nessuna migration è stata eseguita su applicazioni ospiti dal pacchetto.

Per ogni risorsa e azione:

- Nessuna riga: eredita, senza aggiungere restrizioni.
- Righe con ruoli: richiede almeno uno dei ruoli selezionati.
- Una riga con `role_id = NULL`: nega a tutti.

I controlli preesistenti sul proprietario e sulle policy restano la base. Non avere alcuna regola nel database conserva questa base; non rende pubblici i dati. `read` è necessario anche per `write` e `delete`, mentre scrittura e cancellazione non si implicano a vicenda. Nessun ruolo amministrativo scavalca automaticamente un divieto.

Sono valutati FileCabinet e relativi antenati, categorie e relativi antenati, Form e relativi antenati, Formrow. Anche le categorie secondarie del Form applicano restrizioni. Per un Dossier vengono controllati tutti i FileCabinet collegati e il Dossier padre: i dati condivisi rispettano la combinazione più restrittiva e non diventano accessibili scegliendo un altro contenitore. Un livello inferiore può solo restringere l'accesso.

La schermata usa `ilbronza/crud`, il form editor e i fieldset dei pacchetti condivisi. È raggiungibile dai link con lucchetto negli indici FileCabinet, Form e Formrow e dai pulsanti Permessi / Permessi della categoria nella compilazione. Le route sono:

- GET `filecabinet-manager/access/{type}/{key}/edit`
- PUT `filecabinet-manager/access/{type}/{key}`

`type` può essere soltanto `filecabinet`, `category`, `form`, `formrow`; non è un nome di classe arbitrario. Le route richiedono i ruoli `filecabinet.roles.manager`, rispettano le policy della risorsa e i diritti sul proprietario. Un manager può correggere le regole anche quando queste gli negano l'accesso ai contenuti: la gestione dei permessi è distinta dalla compilazione.

Le restrizioni valgono per pagine, richieste dirette, editor e upload, liste, menu, esportazione PDF, allegati e sincronizzazione offline. I campi senza lettura vengono esclusi dai dati offline; quelli senza scrittura sono di sola lettura. Ogni sincronizzazione verifica nuovamente i permessi attuali. I dati già scaricati su un dispositivo scollegato non possono essere revocati retroattivamente; alla riconnessione una modifica non autorizzata viene rifiutata. Le cancellazioni di dossier verificano anche le risposte protette.

I JSON storici `roles` e `permissions` dei Formrow sono conservati nel database per la migrazione e non sono più modificabili dalla vecchia interfaccia. La nuova gestione non li usa come regole concorrenti. La conversione deve distinguere le vecchie azioni `create`/`edit` e i permessi personali Spatie: non si convertono automaticamente in una concessione `write` più ampia.
