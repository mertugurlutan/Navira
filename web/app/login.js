// Demo login parameters are only a convenience; the API remains the source of truth.
const go = role => location.replace(role === 'greeter' ? '/app/greeter.html' : ['operator', 'company_admin'].includes(role) ? '/app/ops.html' : '/app/driver.html');
if (SESSION?.token) go(SESSION.role);
const params = new URLSearchParams(location.search);
if (params.get('demo') === '1') {
  document.getElementById('u').value = 'demo@demo';
  document.getElementById('p').value = 'demo1234';
  document.getElementById('u').focus();
}
document.getElementById('f').onsubmit = async e => {
  e.preventDefault();
  const button = e.currentTarget.querySelector('button[type="submit"]');
  button.disabled = true;button.textContent='Giriş yapılıyor…';e.currentTarget.setAttribute('aria-busy','true');
  document.getElementById('e').textContent = '';
  try { const session = await login(document.getElementById('u').value, document.getElementById('p').value, 'web', document.getElementById('t').value); go(session.role); }
  catch (error) { document.getElementById('e').textContent = error.message; }
  finally { button.disabled = false;button.textContent='Giriş yap';document.getElementById('f').setAttribute('aria-busy','false'); }
};

document.getElementById('password-toggle')?.addEventListener('click',event=>{const input=document.getElementById('p'),show=input.type==='password';input.type=show?'text':'password';event.currentTarget.textContent=show?'Gizle':'Göster';event.currentTarget.setAttribute('aria-label',show?'Şifreyi gizle':'Şifreyi göster');event.currentTarget.setAttribute('aria-pressed',String(show));});
document.getElementById('demo-fill')?.addEventListener('click',()=>{document.getElementById('u').value='demo@demo';document.getElementById('p').value='demo1234';document.getElementById('e').textContent='';document.querySelector('#f button[type="submit"]').focus();});
