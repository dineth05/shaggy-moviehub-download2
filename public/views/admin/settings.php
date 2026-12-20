<?php
// Site settings main content. Requires admin auth.
$csrf = csrfToken();
?>
<header style="display:flex;justify-content:space-between;align-items:center;gap:12px;margin-bottom:14px;flex-wrap:wrap;">
  <div>
    <p class="eyebrow">Website settings</p>
    <h1>Settings</h1>
    <p class="muted">Configure your domain once. Every generated download URL uses it automatically.</p>
  </div>
  <a class="btn btn-quiet" href="/admin/dashboard">&larr; Back to dashboard</a>
</header>

<section class="admin-panel settings-panel">
  <h2>Website domain</h2>
  <form id="settingsForm">
    <input type="hidden" name="csrf_token" value="<?php echo $csrf; ?>">
    <div class="setting-row">
      <label style="margin:0;min-width:150px;">Website domain</label>
      <input type="url" name="site_domain" id="siteDomain" placeholder="https://mydomain.com" required>
    </div>
    <div class="domain-help">Example: https://mydomain.com. Do not include a trailing slash. A movie named "Avengers Endgame" will get the download URL <code>https://mydomain.com/download/avengers-endgame</code>.</div>
    <button class="btn" type="submit">Save domain</button>
    <p id="settingsMessage" class="message" role="status"></p>
  </form>
</section>

<script>
const form = document.getElementById('settingsForm');
const msg = document.getElementById('settingsMessage');
const domainInput = document.getElementById('siteDomain');

async function load() {
  try {
    const r = await fetch('/api/admin/settings', { headers: { 'X-CSRF-Token': document.querySelector('input[name="csrf_token"]').value } });
    if (!r.ok) throw new Error('Unable to load settings.');
    const d = await r.json();
    if (d.site_domain) domainInput.value = d.site_domain;
  } catch (err) {
    msg.textContent = err.message;
    msg.className = 'message err';
  }
}
load();

form.addEventListener('submit', async e => {
  e.preventDefault();
  const btn = e.submitter;
  btn.disabled = true;
  msg.textContent = 'Saving domain&hellip;';
  msg.className = 'message';
  try {
    const r = await fetch('/api/admin/settings', {
      method: 'PATCH',
      headers: {
        'Content-Type': 'application/json',
        'X-CSRF-Token': document.querySelector('input[name="csrf_token"]').value,
      },
      body: JSON.stringify({ site_domain: domainInput.value.trim() }),
    });
    const d = await r.json();
    if (!r.ok) throw new Error(d.error || 'Save failed.');
    msg.textContent = 'Domain saved. New download URLs will use this domain.';
    msg.className = 'message ok';
  } catch (err) {
    msg.textContent = err.message;
    msg.className = 'message err';
  } finally {
    btn.disabled = false;
  }
});
</script>
