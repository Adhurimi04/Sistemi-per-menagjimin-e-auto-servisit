# AUTO PRO

Sistem për menaxhimin e autoservisit. Projekti përdor HTML, CSS dhe JavaScript në frontend, PHP për API-të dhe MySQL/MariaDB për ruajtjen e të dhënave.

## Kërkesat

- XAMPP me Apache, PHP dhe MySQL/MariaDB.
- PHP me shtesat `mysqli` dhe `PDO_MySQL`.
- Për dërgimin e njoftimeve për detyrat, PHP duhet ta ketë aktiv shtesën cURL dhe të jetë konfiguruar `RESEND_API_KEY`.

## Instalimi lokal me XAMPP

1. Vendose projektin te `C:\xampp\htdocs\AutoPro`.
2. Nise Apache dhe MySQL nga XAMPP.
3. Krijo databazën `autopro_db` në phpMyAdmin, pastaj importo `backend/auto_pro.sql`:
   - Hape `http://localhost/phpmyadmin`.
   - Zgjedh **New**, krijo databazën dhe hape para se të importosh.
   - Zgjedh skedarin `backend/auto_pro.sql` dhe kliko **Import** ose **Go**. Skripti ruan rreshtat ekzistues dhe përfshin tabelat `users`, `services`, `bookings`, `service_tasks` dhe `service_catalog`.
4. Për XAMPP, vendos `AUTO_PRO_DB_HOST=127.0.0.1`, `AUTO_PRO_DB_NAME=autopro_db`, `AUTO_PRO_TASKS_DB_NAME=autopro_db`, `AUTO_PRO_DB_USER=root`, `AUTO_PRO_DB_PASSWORD=` dhe `AUTO_PRO_CREATE_DATABASE=0` në variablat e mjedisit ose skedarin privat `backend/config/db.local.php`.
5. Hape `http://localhost/AutoPro/` për faqen kryesore ose `http://localhost/AutoPro/frontend/` për frontend-in me listën e detyrave.
6. Në hosting, importo fillimisht SQL-në në databazën e krijuar nga paneli dhe lëre `AUTO_PRO_CREATE_DATABASE=0`; kërkesat e aplikacionit nuk krijojnë databazë, tabela ose migrime.
7. Krijo llogari nga **Regjistrohu**. Llogaritë e reja marrin rolin `client`.

> `auto_pro.sql` nuk përmban `CREATE DATABASE`, `USE` ose `DROP TABLE`, dhe nuk fshin të dhënat ekzistuese. Skema e përdoruesve dhe rezervimeve krijohet pa importuar të dhëna personale apo hash-e fjalëkalimesh.

### Caktimi i administratorit

Ekzekuto komandën e mëposhtme në PowerShell, duke zëvendësuar emailin me atë të llogarisë:

```powershell
cd C:\xampp\htdocs\AutoPro
& 'C:\xampp\php\php.exe' .\backend\create_admin.php 'emaili-yt@example.com'
```

Dil nga llogaria dhe kyçu përsëri që roli i ri të hyjë në fuqi.

## Databazat

Në XAMPP, aplikacioni mund të përdorë databaza të ndara; në InfinityFree mund t'i vendosësh të gjitha tabelat në një databazë ekzistuese:

- **`users`, `services`, `bookings`** — llogaritë, shërbimet dhe rezervimet.
- **`service_tasks`, `service_catalog`** — detyrat dhe çmimorja.

Të dy lidhjet PHP (PDO për llogaritë/rezervimet dhe MySQLi për detyrat) përdorin të njëjtin host, përdorues, fjalëkalim dhe emër databaze kur parametrat `AUTO_PRO_TASKS_DB_*` nuk mbivendosen. Në hosting me një databazë, sigurohu që `AUTO_PRO_DB_NAME` dhe `AUTO_PRO_TASKS_DB_NAME` të jenë i njëjti emër.

- `AUTO_PRO_DB_HOST`
- `AUTO_PRO_DB_NAME`
- `AUTO_PRO_DB_USER`
- `AUTO_PRO_DB_PASSWORD`
- `AUTO_PRO_CREATE_DATABASE` (`0` për hosting ku databaza krijohet në panel)

Konfigurimi centralizohet te `backend/config/db.php`. `backend/auto_pro.sql` përgatit skemën kur importohet manualisht; me `AUTO_PRO_CREATE_DATABASE=0`, PHP nuk krijon ose ndryshon tabela. Fjalëkalimi duhet të caktohet në mjedisin e serverit ose në `backend/config/db.local.php`, i cili përjashtohet nga Git. Mos vendos fjalëkalime ose çelësa privatë në Git.

Login-i përdor `frontend/js/api.js` për `POST auth.php?action=login`, kërkesë CSRF dhe pastaj `GET auth.php?action=me`; URL-ja e API-së ndërtohet relativisht nga vendndodhja e `api.js`. `GET auth.php` pa `action` kthen me qëllim HTTP 405 dhe nuk është kërkesë kyçjeje. Fjalëkalimet ruhen me `password_hash()` dhe verifikohen me `password_verify()`. Skripti SQL nuk krijon llogari testuese; roli është `client`, `admin` ose `mechanic`. Regjistro llogaritë dhe cakto rolet nga paneli/CLI, jo me fjalëkalime të paracaktuara në SQL.

Faqja kryesore përdor `frontend/js/app.js`; paneli i punëve dhe rezervimeve përdor `frontend/js/tasks.js`. Pas kyçjes, administratorët dhe mekanikët hapin panelin `frontend/`, ndërsa klientët hapin `dashboard.php`. Të gjitha faqet përdorin shtresën e përbashkët `frontend/js/api.js` për komunikimin me backend-in, përfshirë cookie-t e sesionit dhe token CSRF.

## Funksionet

- Klientët mund të regjistrohen, të kyçen, të kërkojnë termine dhe të shohin historikun/statusin e rezervimeve.
- Administratorët mund të krijojnë llogari klientësh dhe mekanikësh, t'u caktojnë targën klientëve, të ndryshojnë rolet, të aktivizojnë/çaktivizojnë llogaritë dhe të menaxhojnë shërbimet. Llogaritë e çaktivizuara nuk mund të kyçen; historiku i tyre ruhet.
- Detyrat e servisit kërkojnë kyçje. Klientët shohin punët e lidhura drejtpërdrejt me llogarinë e tyre, ose me ID/targën e veturës. Administratori mund ta krijojë punën nga rezervimi, duke lidhur klientin dhe veturën; një rezervim nuk krijon faturë pa u regjistruar shërbimi dhe çmimi.
- Administratorët mund të ndryshojnë statusin e rezervimeve, t'u dërgojnë shënim klientëve dhe t'i fshijnë rezervimet. Nëse rezervimi përfundon pasi puna është lidhur, puna shënohet `DONE`; kur rezervimi është përfunduar më parë, puna e re regjistrohet e përfunduar pasi administratori cakton shërbimin dhe çmimin.
- Klientët mund të shkarkojnë faturën PDF të punës së tyre vetëm pasi ajo të jetë `DONE` dhe të ketë çmim pozitiv. Faturat përfshijnë emrin, emailin dhe telefonin e klientit, veturën, shërbimin dhe ndarjen e TVSH-së.
- Administratori mund të zgjedhë shërbime me çmim të paracaktuar ose të vendosë çmim të personalizuar. Çmimorja orientuese është publike te `frontend/#tasks`; çmimet fillestare ruhen në `service_catalog` dhe mund të ndryshohen para regjistrimit të punës. Totali shfaqet me TVSH 18% të përfshirë.
- Detyrat shfaqin çmimin total me TVSH 18% të përfshirë dhe mund të shkarkohen si faturë PDF nga shfletuesi. Bibliotekat jsPDF/AutoTable ngarkohen nga CDN, prandaj kërkohet internet për gjenerimin e faturës.
- PDF-ja përdor të dhënat e kontaktit të dhëna në projekt; plotëso të dhënat fiskale/ligjore të biznesit para përdorimit si faturë zyrtare.
- Rezervimet ruhen në MySQL. EmailJS dërgon njoftim për rezervimin në adresën e autoservisit.

## API-të

- `backend/api/auth.php` — regjistrim, kyçje, dalje, sesioni aktual dhe token CSRF.
- `backend/api/bookings.php` — listim/krijim, përditësim nga administratori dhe fshirje rezervimesh vetëm nga administratori.
- `backend/api/services.php` — listim dhe menaxhim i shërbimeve.
- `backend/api/users.php` — vetëm për administratorë: listim, krijim i klientëve/mekanikëve, menaxhim rolesh, targa, ID e veturës dhe aktivizim/çaktivizim.
- `backend/api/tasks.php` — detyrat e servisit:
  - `GET` — kërkon kyçje dhe filtron detyrat sipas klientit/veturës; `GET?action=pricing` është publik dhe kthen katalogun e çmimeve.
  - `POST` — vetëm administratori mund të krijojë punë me klient/rezervim të lidhur ose ID veture/targë dhe çmim pozitiv; kërkohet token CSRF.
  - `PUT` — administratori mund të ndryshojë statusin (`TODO`, `IN_PROGRESS`, `DONE`); mekaniku lejohet vetëm të kalojë përpara deri në `DONE`; kërkohet token CSRF.
  - `DELETE` — vetëm administratori mund të fshijë detyrën; kërkohet token CSRF.

Rolet, gjendja aktive, ID-ja dhe targa e veturës lexohen nga llogaria në databazë, jo nga të dhënat e dërguara prej shfletuesit. Lidhja e re e rezervimit me klientin ruhet në `service_tasks`; API-ja migron kolonat e nevojshme pa fshirë punët ekzistuese.
