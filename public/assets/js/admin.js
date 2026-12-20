/* SHAGGY DOWNLOAD HUB - Admin dashboard logic */
const $ = s => document.querySelector(s);
const csrf = () => $('#csrfToken').value;
const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));

let editingMovieId = null;
let allMovies = [];
let siteDomain = $('#siteDomain').value || '';

async function api(url, options = {}) {
  const headers = { 'X-CSRF-Token': csrf(), ...(options.headers || {}) };
  if (options.body && !(options.body instanceof FormData) && !headers['Content-Type']) {
    headers['Content-Type'] = 'application/json';
  }
  const r = await fetch(url, { ...options, headers });
  let d;
  try { d = await r.json(); } catch (e) { d = {}; }
  if (r.status === 401) { location.href = '/admin'; throw new Error('Please sign in again.'); }
  if (!r.ok) throw new Error(d.error || 'Request failed.');
  return d;
}

function setMessage(el, text, kind) {
  el.textContent = text;
  el.className = 'message ' + (kind || '');
}

function slugify(s) {
  s = String(s).toLowerCase().trim();
  s = s.replace(/[^a-z0-9]+/g, '-');
  return s.replace(/^-+|-+$/g, '') || 'movie';
}

function updateSlugPreview() {
  const title = $('#inpTitle').value.trim();
  const base = slugify(title);
  $('#slugInput').value = base;
  $('#linkValue').textContent = (siteDomain || '') + '/download/' + base;
  $('#linkBox').hidden = false;
}

async function load() {
  try {
    const [movies, settings] = await Promise.all([
      api('/api/admin/movies'),
      api('/api/settings'),
    ]);
    const movieList = movies || [];
    const stats = { movies: movieList.length, servers: movieList.reduce((sum, m) => sum + ((m.servers || []).length), 0) };
    allMovies = movieList;
    siteDomain = settings.site_domain || siteDomain || '';
    $('#siteDomain').value = siteDomain;

    $('#movieCount').textContent = stats.movies;
    $('#serverCount').textContent = stats.servers;

    renderMovieList(movieList);
    updateSlugPreview();
  } catch (err) {
    $('#adminMovies').textContent = err.message;
  }
}

function renderMovieList(movies) {
  const wrap = $('#adminMovies');
  if (!movies.length) {
    wrap.innerHTML = '<p class="muted">No movies yet. Add your first movie above.</p>';
    return;
  }
  wrap.innerHTML = movies.map(m => {
    const servers = m.servers || [];
    const year = m.release_year ? m.release_year : '';
    const activeServers = servers.filter(s => s.is_active).length;
    return '<div class="admin-movie">'
      + '<div>'
      + '<b>' + esc(m.title) + '</b>'
      + '<small>' + year + ' &middot; <code style="color:#ff647a;">' + esc(m.slug) + '</code> &middot; '
      + (m.is_featured ? 'Featured &middot; ' : '') + (m.is_popular ? 'Popular &middot; ' : '')
      + 'Servers: ' + activeServers + ' / ' + servers.length + '</small>'
      + '</div>'
      + '<div class="movie-actions">'
      + '<button class="btn btn-quiet" data-edit="' + m.id + '" style="padding:7px 10px;font-size:10.5px;">Edit</button>'
      + '<a href="/download/' + esc(m.slug) + '" target="_blank" rel="noopener" class="btn btn-outline" style="padding:7px 10px;font-size:10.5px;">View</a>'
      + '<button class="btn btn-quiet" id="copyLink_' + esc(m.id) + '" data-link="' + esc(m.download_url) + '" style="padding:7px 10px;font-size:10.5px;">Copy link</button>'
      + '<button class="btn danger" data-delete="' + m.id + '" style="padding:7px 10px;font-size:10.5px;">Delete</button>'
      + '</div>'
      + '</div>';
  }).join('');
}

function copyText(text) {
  return navigator.clipboard.writeText(text).then(() => true, () => {
    const ta = document.createElement('textarea');
    ta.value = text;
    ta.style.position = 'fixed';
    ta.style.opacity = '0';
    document.body.appendChild(ta);
    ta.select();
    document.execCommand('copy');
    document.body.removeChild(ta);
    return true;
  });
}

function showToast(text, kind) {
  let toast = $('#toast');
  if (!toast) {
    toast = document.createElement('div');
    toast.id = 'toast';
    toast.className = 'toast';
    document.body.appendChild(toast);
  }
  toast.textContent = text;
  toast.className = 'toast ' + (kind || '') + ' show';
  setTimeout(() => { toast.className = toast.className.replace(' show', ''); }, 2200);
}

// ---- Movie form ----
$('#movieForm').addEventListener('submit', async e => {
  e.preventDefault();
  const btn = $('#movieSubmit');
  const msg = $('#uploadMessage');
  btn.disabled = true;
  setMessage(msg, 'Saving movie&hellip;', '');
  try {
    const payload = {
      title: $('#inpTitle').value.trim(),
      description: $('#inpDesc').value.trim(),
      poster_url: $('#inpPoster').value.trim(),
      release_year: $('#inpYear').value || null,
      provider_url: $('#inpProvider').value.trim(),
      is_featured: !!$('#inpFeatured').checked,
      is_popular: !!$('#inpPopular').checked,
      published: !!$('#inpPublished').checked,
    };
    const url = editingMovieId ? '/api/admin/movies/' + editingMovieId : '/api/admin/movies';
    const data = await api(url, {
      method: editingMovieId ? 'PATCH' : 'POST',
      body: JSON.stringify(payload),
    });
    setMessage(msg, data.message || 'Movie saved.', 'ok');
    $('#movieForm').reset();
    editingMovieId = null;
    $('#editId').value = '';
    $('#movieSubmit').textContent = 'Save & publish movie';
    $('#cancelEdit').hidden = true;
    $('#inpProvider').value = '';
    $('#slugInput').value = '';
    $('#linkBox').hidden = true;
    $('#serverTarget').textContent = 'No movie selected.';
    $('#serverMovieId').value = '';
    $('#serverList').innerHTML = '';
    await load();
    showToast('Movie saved.', 'ok');
  } catch (err) {
    setMessage(msg, err.message, 'err');
  } finally {
    btn.disabled = false;
  }
});

$('#inpTitle').addEventListener('input', updateSlugPreview);

$('#copySlug').addEventListener('click', async () => {
  const val = $('#slugInput').value;
  if (!val) return;
  await copyText(val);
  showToast('Slug copied.', 'ok');
});

$('#copyLink').addEventListener('click', async () => {
  const val = $('#linkValue').textContent;
  if (!val || val.endsWith('/download/')) return;
  await copyText(val);
  showToast('Download URL copied.', 'ok');
});

$('#cancelEdit').addEventListener('click', () => {
  editingMovieId = null;
  $('#movieForm').reset();
  $('#editId').value = '';
  $('#movieSubmit').textContent = 'Save & publish movie';
  $('#cancelEdit').hidden = true;
  $('#inpProvider').value = '';
  $('#slugInput').value = '';
  $('#linkBox').hidden = true;
  $('#serverTarget').textContent = 'No movie selected.';
  $('#serverMovieId').value = '';
  $('#serverList').innerHTML = '';
});

// ---- Movie list actions ----
$('#adminMovies').addEventListener('click', async e => {
  const edit = e.target.closest('[data-edit]');
  if (edit) {
    const id = edit.dataset.edit;
    const m = allMovies.find(x => String(x.id) === String(id));
    if (!m) return;
    $('#editId').value = m.id;
    $('#inpTitle').value = m.title;
    $('#inpDesc').value = m.description || '';
    $('#inpPoster').value = m.poster_url || '';
    $('#inpYear').value = m.release_year || '';
    $('#inpFeatured').checked = !!m.is_featured;
    $('#inpPopular').checked = !!m.is_popular;
    $('#inpPublished').checked = !!m.published;
    updateSlugPreview();
    editingMovieId = m.id;
    $('#movieSubmit').textContent = 'Update movie';
    $('#cancelEdit').hidden = false;
    $('#serverTarget').textContent = 'Servers for: ' + esc(m.title);
    $('#serverMovieId').value = m.id;
    await loadServers(m.id);
    $('#movieForm').scrollIntoView({ behavior: 'smooth', block: 'start' });
    return;
  }
  const copy = e.target.closest('[data-link]');
  if (copy) {
    await copyText(copy.dataset.link);
    showToast('Download URL copied.', 'ok');
    return;
  }
  const del = e.target.closest('[data-delete]');
  if (del) {
    const id = del.dataset.delete;
    if (!confirm('Delete this movie? Its download servers will also be removed.')) return;
    try {
      await api('/api/admin/movies/' + id, { method: 'DELETE' });
      showToast('Movie deleted.', 'ok');
      await load();
    } catch (err) { alert(err.message); }
    return;
  }
});

// ---- Search ----
$('#movieSearch').addEventListener('input', e => {
  const q = e.target.value.trim().toLowerCase();
  const filtered = allMovies.filter(x => [x.title, x.slug, String(x.release_year)].join(' ').toLowerCase().includes(q));
  renderMovieList(filtered);
});

// ---- Servers ----
async function loadServers(movieId) {
  try {
    const movie = allMovies.find(x => String(x.id) === String(movieId));
    const servers = (movie && movie.servers) || [];
    $('#serverList').innerHTML = servers.length
      ? servers.map(s => '<div class="admin-movie" style="font-size:12px;"><div><b>' + esc(s.name) + '</b><small style="word-break:break-all;">' + esc(s.url) + '</small></div><div class="movie-actions"><button class="btn btn-quiet danger" data-del-srv="' + s.id + '" style="padding:6px 9px;font-size:10px;">Remove</button></div></div>').join('')
      : '<p class="muted">No servers yet. Add one below.</p>';
  } catch (err) {
    $('#serverList').textContent = err.message;
  }
}

$('#serverForm').addEventListener('submit', async e => {
  e.preventDefault();
  const btn = e.submitter;
  const msg = $('#serverMessage');
  const movieId = $('#serverMovieId').value;
  if (!movieId) { setMessage(msg, 'Select a movie first.', 'err'); return; }
  btn.disabled = true;
  setMessage(msg, 'Adding server&hellip;', '');
  try {
    await api('/api/admin/servers', {
      method: 'POST',
      body: JSON.stringify({
        movie_id: parseInt(movieId),
        name: $('#srvName').value.trim(),
        url: $('#srvUrl').value.trim(),
      }),
    });
    setMessage(msg, 'Server added.', 'ok');
    $('#srvName').value = '';
    $('#srvUrl').value = '';
    const m = allMovies.find(x => String(x.id) === String(movieId));
    if (m) await loadServers(m.id);
    await load();
  } catch (err) {
    setMessage(msg, err.message, 'err');
  } finally {
    btn.disabled = false;
  }
});

$('#serverList').addEventListener('click', async e => {
  const del = e.target.closest('[data-del-srv]');
  if (!del) return;
  if (!confirm('Remove this download server?')) return;
  try {
    await api('/api/admin/servers/' + del.dataset.delSrv, { method: 'DELETE' });
    const movieId = $('#serverMovieId').value;
    const m = allMovies.find(x => String(x.id) === String(movieId));
    if (m) await loadServers(m.id);
    await load();
  } catch (err) { alert(err.message); }
});

// ---- Logout ----
$('#logoutBtn').addEventListener('click', async () => {
  try {
    await api('/api/admin/logout', { method: 'POST' });
  } catch (e) { /* ignore */ }
  location.href = '/admin';
});

load();
