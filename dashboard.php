<?php
declare(strict_types=1);

require_once __DIR__ . '/backend/bootstrap.php';
app_start_session();
if (empty($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}
?>
<!DOCTYPE html>
<html lang="sq">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="description" content="Paneli AUTO PRO për rezervime, shërbime dhe historikun e servisit.">
  <title>Paneli | AUTO PRO</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="style.css?v=3">
</head>
<body class="dashboard-page">
  <header class="header">
    <nav class="navbar container">
      <a href="index.html" class="logo">
        <span class="logo-icon">AP</span>
        <span>AUTO <strong>PRO</strong><small>AUTOSERVICE &amp; DIAGNOSTICS</small></span>
      </a>
      <div class="dashboard-nav">
        <a href="index.html">Faqja kryesore</a>
        <button type="button" class="logout-button" id="logout-button">Dil nga llogaria</button>
      </div>
    </nav>
  </header>
  <main class="container dashboard-main">
    <section class="dashboard-heading">
      <span class="eyebrow" id="dashboard-role">PANELI AUTO PRO</span>
      <h1>Përshëndetje, <span id="dashboard-name">...</span></h1>
      <p class="dashboard-lead" id="dashboard-intro">Po ngarkohen të dhënat e llogarisë.</p>
    </section>

    <section class="dashboard-stats" id="dashboard-stats" aria-label="Përmbledhje"></section>

    <section class="dashboard-panel" id="booking-panel">
      <div class="panel-heading">
        <div><span class="eyebrow">SHËRBIMI YT I RADHËS</span><h2>Kërko një termin</h2></div>
      </div>
      <form id="dashboard-booking-form" class="dashboard-booking-form">
        <div class="form-row">
          <div class="form-group">
            <label for="booking-service">Shërbimi</label>
            <select id="booking-service" name="service_id" required><option value="">Duke ngarkuar...</option></select>
          </div>
          <div class="form-group">
            <label for="booking-date">Data e preferuar</label>
            <input id="booking-date" name="booking_date" type="date" required>
          </div>
        </div>
        <div class="form-group">
          <label for="booking-vehicle">Vetura</label>
          <input id="booking-vehicle" name="vehicle" type="text" maxlength="160" placeholder="p.sh. VW Golf 7">
        </div>
        <div class="form-group">
          <label for="booking-message">Përshkrimi (opsional)</label>
          <textarea id="booking-message" name="message" rows="3" maxlength="3000" placeholder="Përshkruaj shkurt problemin ose kërkesën..."></textarea>
        </div>
        <button class="btn btn-primary" type="submit">Dërgo kërkesën <span>↗</span></button>
        <p id="booking-status" class="form-disclaimer" role="status" aria-live="polite"></p>
      </form>
    </section>

    <section class="dashboard-panel">
      <div class="panel-heading">
        <div><span class="eyebrow">REZERVIMET</span><h2 id="history-title">Historiku yt</h2></div>
      </div>
      <a class="dashboard-task-link" href="frontend/#tasks">Shiko punët e servisit dhe faturat PDF ↗</a>
      <div id="bookings-list" class="bookings-list" aria-live="polite"></div>
    </section>

    <section class="dashboard-panel admin-only" id="clients-panel" hidden>
      <div class="panel-heading">
        <div><span class="eyebrow">PËRDORUESIT</span><h2>Stafi dhe klientët</h2></div>
      </div>
      <form id="create-user-form" class="user-create-form">
        <div class="form-group">
          <label for="user-name">Emri dhe mbiemri</label>
          <input id="user-name" name="name" type="text" minlength="2" maxlength="120" required>
        </div>
        <div class="form-group">
          <label for="user-email">Emaili</label>
          <input id="user-email" name="email" type="email" maxlength="190" required>
        </div>
        <div class="form-group">
          <label for="user-phone">Telefoni</label>
          <input id="user-phone" name="phone" type="tel" maxlength="40">
        </div>
        <div class="form-group">
          <label for="user-password">Fjalëkalimi (minimumi 10 karaktere)</label>
          <input id="user-password" name="password" type="password" minlength="10" maxlength="72" autocomplete="new-password" required>
        </div>
        <div class="form-group">
          <label for="user-role">Roli</label>
          <select id="user-role" name="role">
            <option value="client">Klient</option>
            <option value="mechanic">Mekanik</option>
          </select>
        </div>
        <div class="form-group">
          <label for="user-plate">Targa e veturës (për klient)</label>
          <input id="user-plate" name="vehicle_plate" type="text" maxlength="30" placeholder="p.sh. 04-555-AB">
        </div>
        <button class="btn btn-primary" type="submit">Krijo llogarinë</button>
      </form>
      <p id="create-user-status" class="form-disclaimer" role="status" aria-live="polite"></p>
      <div class="table-wrap" id="clients-list"></div>
    </section>

    <section class="dashboard-panel admin-only" id="services-panel" hidden>
      <div class="panel-heading">
        <div><span class="eyebrow">KATALOGU</span><h2>Menaxho shërbimet</h2></div>
      </div>
      <form id="service-form" class="service-form">
        <div class="form-group"><label for="service-name">Emri i shërbimit</label><input id="service-name" name="name" required minlength="2" maxlength="120"></div>
        <div class="form-group"><label for="service-description">Përshkrimi</label><input id="service-description" name="description" maxlength="500"></div>
        <div class="form-group"><label for="service-price">Çmimi bazë (EUR)</label><input id="service-price" name="price" type="number" min="0" max="99999999.99" step="0.01" required></div>
        <button class="btn btn-primary" type="submit">Shto shërbim</button>
      </form>
      <div id="services-list" class="services-admin-list"></div>
      <div class="panel-heading"><div><span class="eyebrow">ZBRITJE AKTIVE</span><h2>Menaxho ofertat</h2></div></div>
      <form id="promotion-form" class="service-form">
        <div class="form-group"><label for="promotion-service">Shërbimi</label><select id="promotion-service" name="service_id" required></select></div>
        <div class="form-group"><label for="promotion-title">Titulli i ofertës</label><input id="promotion-title" name="title" maxlength="160" required></div>
        <div class="form-group"><label for="promotion-discount">Zbritje (%)</label><input id="promotion-discount" name="discount_percent" type="number" min="0" max="100" step="0.01"></div>
        <div class="form-group"><label for="promotion-price">Çmim ofertë (EUR)</label><input id="promotion-price" name="offer_price" type="number" min="0.01" max="99999999.99" step="0.01"></div>
        <div class="form-group"><label for="promotion-start">Fillon</label><input id="promotion-start" name="starts_at" type="datetime-local" required></div>
        <div class="form-group"><label for="promotion-end">Skadon</label><input id="promotion-end" name="ends_at" type="datetime-local" required></div>
        <button class="btn btn-primary" type="submit">Krijo ofertën</button>
      </form>
      <div id="promotions-list" class="services-admin-list"></div>
    </section>
    <p id="dashboard-status" class="account-status" role="status" aria-live="polite"></p>
  </main>
  <script src="https://cdn.jsdelivr.net/npm/@emailjs/browser@4/dist/email.min.js" defer></script>
  <script src="frontend/js/api.js?v=3" defer></script>
  <script src="assets/dashboard.js?v=3" defer></script>
</body>
</html>
