<?php
// Admin login main content.
$csrf = csrfToken();
?>
<main class="login-card">
  <a class="admin-brand" href="/"><img class="admin-logo" src="/assets/images/logo.svg" alt="SDH logo"> <span>ADMIN</span></a>
  <p class="eyebrow">Private control panel</p>
  <h1>Admin sign in</h1>
  <p class="muted">Sign in to manage movies, download servers and site settings.</p>
  <form id="loginForm">
    <?php echo csrfField(); ?>
    <label>Username<input name="username" autocomplete="username" required></label>
    <label>Password<input name="password" type="password" autocomplete="current-password" required></label>
    <button class="btn" type="submit">Sign in</button>
    <p id="message" class="message" role="status"></p>
  </form>
  <a class="back" href="/">&larr; Back to public website</a>
</main>
<script>
document.getElementById('loginForm').addEventListener('submit', async e => {
  e.preventDefault();
  const form = e.currentTarget;
  const msg = document.getElementById('message');
  msg.textContent = 'Signing in&hellip;';
  msg.className = 'message';
  try {
    const r = await fetch('/api/admin/login', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': document.querySelector('input[name="csrf_token"]').value },
      body: JSON.stringify({ username: form.username.value, password: form.password.value }),
    });
    const result = await r.json();
    if (!r.ok) throw new Error(result.error || 'Login failed.');
    location.href = '/admin/dashboard';
  } catch (err) {
    msg.textContent = err.message;
    msg.className = 'message err';
  }
});
</script>
