<?php
// Download page main content. Variables available: $movie, $servers.
$title = esc($movie['title'] ?? '');
$year = $movie['release_year'] ? esc($movie['release_year']) : '';
$poster = !empty($movie['poster_url']) ? esc($movie['poster_url']) : '';
$desc = esc($movie['description'] ?? '');
$slug = esc($movie['slug'] ?? '');
$pageUrl = (string)($meta['canonical'] ?? '');
?>
<div class="download-page">
  <div class="download-hero">
    <?php if ($poster): ?>
      <img class="poster" src="<?php echo $poster; ?>" alt="<?php echo $title; ?>">
    <?php else: ?>
      <div class="poster poster-placeholder" style="width:clamp(180px,26vw,300px);height:auto;aspect-ratio:2/3;"><span>&#9654;</span></div>
    <?php endif; ?>
    <div class="download-info">
      <h1><?php echo $title; ?> <span style="font-weight:500;font-size:0.55em;opacity:.8;">&#8226; <?php echo $year; ?></span></h1>
      <div class="download-meta">
        <span>SHAGGY DOWNLOAD HUB</span>
        <span>Authorized downloads</span>
      </div>
      <?php if ($desc !== ''): ?>
        <p class="download-desc"><?php echo nl2br($desc); ?></p>
      <?php endif; ?>
      <div class="download-meta" style="margin-top:14px;">
        <span>Download page: <b style="color:var(--text);word-break:break-all;"><?php echo esc($pageUrl); ?></b></span>
      </div>
    </div>
  </div>

  <div class="servers-section">
    <div class="servers-heading">
      <h2>Available download servers</h2>
      <div class="server-count"><?php echo count($servers); ?> server<?php echo count($servers) !== 1 ? 's' : ''; ?> available</div>
    </div>
    <div id="serversLoading" class="server-grid" style="opacity:0.6;pointer-events:none;">
      <div class="server-card"><div class="server-name">Loading&hellip;</div><div class="loader"></div></div>
      <div class="server-card"><div class="server-name">Loading&hellip;</div><div class="loader"></div></div>
      <div class="server-card"><div class="server-name">Loading&hellip;</div><div class="loader"></div></div>
    </div>
    <div id="serversGrid" class="server-grid" hidden>
      <?php foreach ($servers as $s): ?>
        <div class="server-card">
          <div class="server-name"><?php echo esc($s['name'] ?? 'Server'); ?></div>
          <a class="server-btn" href="<?php echo esc($s['url'] ?? '#'); ?>" target="_blank" rel="noopener noreferrer">Open download page &#8594;</a>
        </div>
      <?php endforeach; ?>
      <?php if (empty($servers)): ?>
        <div class="server-card" style="grid-column:1/-1;color:var(--muted);">
          No authorized download servers are currently available for this movie.
        </div>
      <?php endif; ?>
    </div>
    <div id="serversError" class="state-box" hidden>
      <h2>No servers available</h2>
      <p>There are no authorized download servers configured for this movie at the moment.</p>
      <a href="/" class="btn">Return to homepage</a>
    </div>
  </div>
</div>

<script>
// Fetch the movie and its authorized servers, then render with loading/error states.
async function load() {
  const loading = document.getElementById('serversLoading');
  const grid = document.getElementById('serversGrid');
  const error = document.getElementById('serversError');
  try {
    const r = await fetch('/api/movie/<?php echo $slug; ?>');
    if (!r.ok) throw new Error('Movie not found.');
    const data = await r.json();
    const servers = data.servers || [];
    loading.hidden = true;
    if (servers.length === 0) {
      error.hidden = false;
      return;
    }
    grid.hidden = false;
    grid.innerHTML = servers.map(s => {
      return '<div class="server-card">'
        + '<div class="server-name">'+esc(s.name||'Server')+'</div>'
        + '<a class="server-btn" href="'+esc(s.url)+'" target="_blank" rel="noopener noreferrer">Open download page &#8594;</a>'
        + '</div>';
    }).join('');
    document.querySelector('.server-count').textContent = servers.length + ' server' + (servers.length !== 1 ? 's' : '') + ' available';
  } catch (err) {
    loading.hidden = true;
    error.hidden = false;
  }
}
const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
load();
</script>
