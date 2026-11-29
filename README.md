# AUTO PRO

Sistem për menaxhimin e autoservisit. Projekti përdor HTML, CSS dhe JavaScript në frontend, PHP për API-të dhe MySQL/MariaDB për ruajtjen e të dhënave.

## Kërkesat

- XAMPP me Apache, PHP dhe MySQL/MariaDB.
- PHP me shtesat `mysqli` dhe `PDO_MySQL`.
- Për dërgimin e njoftimeve për detyrat, PHP duhet ta ketë aktiv shtesën cURL dhe të jetë konfiguruar `RESEND_API_KEY`.

## Instalimi lokal me XAMPP

1. Vendose projektin te `C:\xampp\htdocs\AutoPro`.
2. Nise Apache dhe MySQL nga XAMPP.
3. Importo `backend/autopro_db.sql` në phpMyAdmin:
   - Hape `http://localhost/phpmyadmin`.
   - Zgjedh **Import**.
   - Zgjedh skedarin `backend/autopro_db.sql` dhe kliko **Import** ose **Go**.
4. Hape `http://localhost/AutoPro/` për faqen kryesore ose `http://localhost/AutoPro/frontend/` për frontend-in me listën e detyrave.
5. Databaza `auto pro`, tabelat e llogarive/rezervimeve dhe shërbimet fillestare krijohen automatikisht kur përdoret aplikacioni. Fushat e reja për targën dhe gjendjen aktive shtohen automatikisht pa fshirë llogaritë ekzistuese.
6. Krijo llogari nga **Regjistrohu**. Llogaritë e reja marrin rolin `client`.

> **Kujdes:** Importi i `autopro_db.sql` zëvendëson tabelën `service_tasks` në databazën `autopro_db`. Bëj kopje rezervë para importimit nëse ke të dhëna që dëshiron t'i ruash. Skedari është eksport i të dhënave në momentin kur u krijua; nuk përditësohet automatikisht pas ndryshimeve të mëvonshme në databazë.

### Caktimi i administratorit

Ekzekuto komandën e mëposhtme në PowerShell, duke zëvendësuar emailin me atë të llogarisë:

```powershell
cd C:\xampp\htdocs\AutoPro
& 'C:\xampp\php\php.exe' .\backend\create_admin.php 'emaili-yt@example.com'
```

Dil nga llogaria dhe kyçu përsëri që roli i ri të hyjë në fuqi.

## Databazat

Projekti përdor dy databaza të ndara:

- **`auto pro`** — llogaritë, shërbimet dhe rezervimet. Skema krijohet automatikisht nga `backend/bootstrap.php`.
- **`autopro_db`** — tabela `service_tasks` për detyrat e servisit. Skema dhe të dhënat fillestare gjenden te `backend/autopro_db.sql`.

Në konfigurimin standard të XAMPP, lidhja e aplikacionit me `auto pro` përdor përdoruesin `root` pa fjalëkalim. Për databazën e aplikacionit mund të caktohen këto variabla mjedisi:

- `AUTO_PRO_DB_HOST`
- `AUTO_PRO_DB_NAME`
- `AUTO_PRO_DB_USER`
- `AUTO_PRO_DB_PASSWORD`

Konfigurimi i databazave centralizohet në `backend/config/db.php`. Lidhja me `autopro_db` përdor si parazgjedhje të njëjtin host, përdorues dhe fjalëkalim si databaza e aplikacionit, por mund të mbivendoset me `AUTO_PRO_TASKS_DB_HOST`, `AUTO_PRO_TASKS_DB_NAME`, `AUTO_PRO_TASKS_DB_USER` dhe `AUTO_PRO_TASKS_DB_PASSWORD`. Për dërgimin e njoftimeve me email gjatë krijimit të detyrës, cakto `RESEND_API_KEY` në mjedisin e PHP-së. Mos vendos çelësa privatë në kod ose në Git.

Faqja kryesore përdor `frontend/js/app.js`; paneli i punëve dhe rezervimeve përdor `frontend/js/tasks.js`. Pas kyçjes, administratorët dhe mekanikët hapin panelin `frontend/`, ndërsa klientët hapin `dashboard.php`. Të gjitha faqet përdorin shtresën e përbashkët `frontend/js/api.js` për komunikimin me backend-in, përfshirë cookie-t e sesionit dhe token CSRF.

## Funksionet

- Klientët mund të regjistrohen, të kyçen, të kërkojnë termine dhe të shohin historikun/statusin e rezervimeve.
- Administratorët mund të krijojnë llogari klientësh dhe mekanikësh, t'u caktojnë targën klientëve, të ndryshojnë rolet, të aktivizojnë/çaktivizojnë llogaritë dhe të menaxhojnë shërbimet. Llogaritë e çaktivizuara nuk mund të kyçen; historiku i tyre ruhet.
- Detyrat e servisit kërkojnë kyçje. Klientët shohin detyrat vetëm kur përputhet ID-ja e veturës ose targa e lidhur me llogarinë e tyre. Vetëm administratori krijon ose fshin detyra; mekaniku mund t'i kalojë detyrat përpara nga pritja në proces/përfundim ose nga procesi në përfundim.
- Administratorët mund të ndryshojnë statusin e rezervimeve, t'u dërgojnë shënim klientëve dhe t'i fshijnë rezervimet. Klientët mund të shkarkojnë faturën PDF të një pune vetëm pasi statusi të jetë `DONE`.
- Administratori mund të zgjedhë shërbime me çmim të paracaktuar ose të vendosë çmim të personalizuar. Lista e çmimeve dhe kolona e re e çmimit krijohen nga `tasks.php` pa fshirë të dhënat ekzistuese.
- Detyrat shfaqin çmimin total me TVSH 18% të përfshirë dhe mund të shkarkohen si faturë PDF nga shfletuesi. Bibliotekat jsPDF/AutoTable ngarkohen nga CDN, prandaj kërkohet internet për gjenerimin e faturës.
- PDF-ja përdor të dhënat e kontaktit të dhëna në projekt; plotëso të dhënat fiskale/ligjore të biznesit para përdorimit si faturë zyrtare.
- Rezervimet ruhen në MySQL. EmailJS dërgon njoftim për rezervimin në adresën e autoservisit.

## API-të

- `backend/api/auth.php` — regjistrim, kyçje, dalje, sesioni aktual dhe token CSRF.
- `backend/api/bookings.php` — listim/krijim, përditësim nga administratori dhe fshirje rezervimesh vetëm nga administratori.
- `backend/api/services.php` — listim dhe menaxhim i shërbimeve.
- `backend/api/users.php` — vetëm për administratorë: listim, krijim i klientëve/mekanikëve, menaxhim rolesh, targa, ID e veturës dhe aktivizim/çaktivizim.
- `backend/api/tasks.php` — detyrat e servisit:
  - `GET` — kërkon kyçje; klienti sheh vetëm veturën e lidhur me llogarinë e tij. Përfshin çmimet e detyrave dhe katalogun e shërbimeve.
  - `POST` — vetëm administratori mund të krijojë detyrë me ID veture ose targë dhe çmim; kërkohet token CSRF.
  - `PUT` — administratori mund të ndryshojë statusin (`TODO`, `IN_PROGRESS`, `DONE`); mekaniku lejohet vetëm të kalojë përpara deri në `DONE`; kërkohet token CSRF.
  - `DELETE` — vetëm administratori mund të fshijë detyrën; kërkohet token CSRF.

Rolet, gjendja aktive, ID-ja dhe targa e veturës lexohen nga llogaria në databazë, jo nga të dhënat e dërguara prej shfletuesit. Administratori mund të krijojë llogari klienti me targë dhe detyra të lidhura me atë targë.
