// Login page (moved out of index.html for the Content-Security-Policy).
const go = role => location.replace(['operator', 'company_admin'].includes(role) ? 'ops.html' : 'driver.html');
if (SESSION?.token) go(SESSION.role);
document.getElementById('f').onsubmit = async e => {
  e.preventDefault();
  const button = e.currentTarget.querySelector('button[type="submit"]');
  button.disabled = true;
  document.getElementById('e').textContent = '';
  try { const session = await login(document.getElementById('u').value, document.getElementById('p').value); go(session.role); }
  catch (error) { document.getElementById('e').textContent = error.message; }
  finally { button.disabled = false; }
};
