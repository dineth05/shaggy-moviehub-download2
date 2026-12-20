<?php
// Admin dashboard main content. Variables available: $stats (array).
$csrf = csrfToken();
?>
<input type="hidden" id="csrfToken" value="<?php echo $csrf; ?>">
<input type="hidden" id="siteDomain" value="<?php echo esc((string)($meta['canonical'] ?? '')); ?>">

<header style="display:flex;justify-content:space-between;align-items:center;gap:12px;margin-bottom:12px;flex-wrap:wrap;">
  <div>
    <p class="eyebrow">Content management</p>
    <h1>Dashboard</h1>
    <p class="muted">Upload only films you own or are licensed to distribute.</p>
  </div>
  <button class="btn btn-quiet" id="logoutBtn">Log out</button>
</header>

<div class="stats-grid">
  <article class="stat-card"><span>Home movies</span><strong id="movieCount"><?php echo (int)($stats['movies'] ?? 0); ?></strong></article>
  <article class="stat-card"><span>Download servers</span><strong id="serverCount"><?php echo (int)($stats['servers'] ?? 0); ?></strong></article>
</div>

<div class="admin-grid">
  <!-- Left: add movie + movie management -->
  <section class="admin-panel">
    <h2>Add a movie</h2>
    <form id="movieForm">
      <input type="hidden" name="csrf_token" value="<?php echo $csrf; ?>">
      <input type="hidden" name="id" id="editId">
      <label>Movie name<input name="title" id="inpTitle" required maxlength="200" placeholder="e.g. Avengers Endgame"></label>

      <div class="slug-row">
        <label style="margin:0;">Slug</label>
        <input class="slug-input readonly" id="slugInput" readonly placeholder="auto-generated">
        <button type="button" class="copy-btn" id="copySlug" title="Copy slug">Copy</button>
      </div>
      <div class="link-box" id="linkBox" hidden>
        <b>Generated download URL</b>
        <span class="link-value" id="linkValue"></span>
        <button type="button" class="copy-btn" id="copyLink" title="Copy download URL">Copy</button>
      </div>

      <label>Authorized provider page URL<input name="provider_url" id="inpProvider" type="url" placeholder="https://cinesubz.lk/zt-links/example/"></label>
      <div class="field-hint">Authorized provider page URL where users can download. Only links you are authorized to use. No fake, scraped or bypassed links.</div>

      <label>Description<textarea name="description" id="inpDesc" rows="3" placeholder="Short movie description"></textarea></label>
      <label>Poster image URL<input name="poster_url" id="inpPoster" type="url" placeholder="https://..."></label>
      <label>Release year<input name="release_year" id="inpYear" type="number" min="1888" max="2100"></label>
      <div class="flag-row">
        <label><input type="checkbox" name="is_popular" id="inpPopular"> Show in Most Popular</label>
        <label><input type="checkbox" name="is_featured" id="inpFeatured"> Featured movie</label>
        <label><input type="checkbox" name="published" id="inpPublished" checked> Publish on homepage</label>
      </div>
      <button class="btn" id="movieSubmit" type="submit">Save &amp; publish movie</button>
      <button type="button" class="btn btn-quiet" id="cancelEdit" hidden>Cancel edit</button>
      <p id="uploadMessage" class="message" role="status"></p>
    </form>

    <h2 class="manage-heading">Manage movies</h2>
    <label style="margin:0;">Search movies<input type="search" id="movieSearch" placeholder="Filter by title or slug"></label>
    <div id="adminMovies" class="admin-movies">Loading&hellip;</div>
  </section>

  <!-- Right: download servers for the selected movie -->
  <section class="admin-panel" style="position:sticky;top:20px;">
    <h2>Download servers</h2>
    <p class="muted">Add authorized download servers for the movie being edited.</p>
    <div id="serverTarget" class="muted" style="margin-bottom:12px;">No movie selected.</div>
    <form id="serverForm">
      <input type="hidden" name="csrf_token" value="<?php echo $csrf; ?>">
      <input type="hidden" name="movie_id" id="serverMovieId">
      <label>Server name<input name="name" id="srvName" placeholder="e.g. Server 1"></label>
      <label>Server URL<input name="url" id="srvUrl" type="url" placeholder="https://..."></label>
      <button class="btn" type="submit">Add server</button>
      <p id="serverMessage" class="message" role="status"></p>
    </form>
    <div id="serverList" style="margin-top:14px;"></div>
  </section>
</div>

<script defer src="/assets/js/admin.js"></script>
