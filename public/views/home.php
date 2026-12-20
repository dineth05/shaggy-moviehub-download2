<?php
// Homepage main content. Variables available: $movies (array).
function card(array $m): string {
    $title = esc($m['title'] ?? '');
    $year = $m['release_year'] ? esc($m['release_year']) : '';
    $poster = !empty($m['poster_url']) ? esc($m['poster_url']) : '';
    $img = $poster
        ? '<img class="poster" loading="lazy" src="' . $poster . '" alt="' . $title . '">'
        : '<div class="poster poster-placeholder"><span>&#9654;</span></div>';
    return '<a class="movie-card" href="/download/' . esc($m['slug']) . '">'
        . $img
        . '<div class="movie-title">' . $title . '</div>'
        . '<div class="movie-meta">' . $year . '</div>'
        . '</a>';
}
?>
<section class="hero-banner">
  <div class="hero-copy">
    <p class="eyebrow">Your private cinema</p>
    <h1>Every story.<br><span>One download destination.</span></h1>
    <p>Discover your next favourite movie and download it from authorized servers.</p>
    <a href="#all" class="hero-cta">Explore movies <b>&#8594;</b></a>
  </div>
  <div class="banner-brand">
    <img src="/assets/images/logo.svg" alt="SDH logo">
    <b>SHAGGY</b>
    <small>DOWNLOAD HUB &bull; EST. 2026</small>
  </div>
  <div class="banner-lines"></div>
</section>

<section class="section" id="latest">
  <div class="section-heading">
    <div>
      <p class="eyebrow">Newly added</p>
      <h2>Latest movies <span>&#10023;</span></h2>
    </div>
  </div>
  <div id="latestGrid" class="movie-grid">
    <?php foreach (array_slice($movies, 0, 8) as $m) { echo card($m); } ?>
  </div>
</section>

<section class="section" id="popular">
  <div class="section-heading">
    <div>
      <p class="eyebrow">Handpicked for you</p>
      <h2>Most popular <span>&#10023;</span></h2>
    </div>
    <div class="section-note">TOTAL MOVIES: <b id="homeMovieCount"><?php echo count($movies); ?></b></div>
  </div>
  <div id="popularGrid" class="movie-grid">
    <?php
    $popular = array_filter($movies, fn($m) => !empty($m['is_popular']));
    $popular = $popular ? array_values($popular) : array_slice($movies, 0, 8);
    foreach (array_slice($popular, 0, 8) as $m) { echo card($m); }
    ?>
  </div>
</section>

<section class="section all-section" id="all">
  <div class="section-heading">
    <div>
      <p class="eyebrow">The collection</p>
      <h2>Explore all movies</h2>
    </div>
    <span id="resultCount" class="result-count"><?php echo count($movies); ?> FILMS</span>
  </div>
  <div id="movieGrid" class="movie-grid">
    <?php foreach ($movies as $m) { echo card($m); } ?>
  </div>
</section>

<script>
// Client-side search over the already-loaded movie list (progressive enhancement).
const movies = <?php echo json_encode(array_map(fn($m)=>['id'=>$m['id'],'title'=>$m['title'],'slug'=>$m['slug'],'release_year'=>$m['release_year']], $movies)); ?>;
const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const cardC = m => {
  const year = m.release_year ? m.release_year : '';
  const img = m.poster ? '<img class="poster" loading="lazy" src="'+esc(m.poster)+'" alt="'+esc(m.title)+'">' : '<div class="poster poster-placeholder"><span>&#9654;</span></div>';
  return '<a class="movie-card" href="/download/'+esc(m.slug)+'">'+img+'<div class="movie-title">'+esc(m.title)+'</div><div class="movie-meta">'+year+'</div></a>';
};
const render = (grid, items) => { grid.innerHTML = items.length ? items.map(cardC).join('') : '<div class="empty">No movies found. Try another search.</div>'; };
document.getElementById('searchInput')?.addEventListener('input', function(e){
  const q = e.target.value.trim().toLowerCase();
  const popularSec = document.getElementById('popular');
  if (q) { popularSec.hidden = true; }
  else { popularSec.hidden = false; }
  const filtered = movies.filter(x => [x.title, String(x.release_year)].join(' ').toLowerCase().includes(q));
  render(document.getElementById('movieGrid'), filtered);
  document.getElementById('resultCount').textContent = filtered.length + ' RESULTS';
});
</script>
