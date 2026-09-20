// JS Front (UX + submit AJAX)
window.addEventListener('DOMContentLoaded', () => {
  const form = document.getElementById('loginForm');
  const submitBtn = document.getElementById('submitBtn');
  const btnText = submitBtn.querySelector('.btn-text');
  const btnSpin = submitBtn.querySelector('.btn-spinner');
  const email = document.getElementById('email');
  const password = document.getElementById('password');
  const capsWarn = document.getElementById('capsWarn');
  const togglePw = document.getElementById('togglePw');

  // Toggle mot de passe
  if (togglePw && password) {
    togglePw.addEventListener('click', () => {
      const isPw = password.type === 'password';
      password.type = isPw ? 'text' : 'password';
      togglePw.innerHTML = isPw ? '<i class="fa-regular fa-eye-slash"></i>' : '<i class="fa-regular fa-eye"></i>';
    });
  }

  // Détection Caps Lock
  if (password && capsWarn) {
    const capsHandler = (e) => {
      capsWarn.style.display = (e.getModifierState && e.getModifierState('CapsLock')) ? 'block' : 'none';
    };
    password.addEventListener('keydown', capsHandler);
    password.addEventListener('keyup', capsHandler);
    password.addEventListener('blur', () => { capsWarn.style.display = 'none'; });
  }

  // Astuce: quand la page charge, forcer une lecture/écriture pour stabiliser l'autofill
  requestAnimationFrame(() => {
    if (email) email.value = email.value;
    if (password) password.value = password.value;
  });

  form.addEventListener('submit', async (e) => {
    e.preventDefault();
    e.stopPropagation();

    // Laisse l'autofill finir avant de valider
    await new Promise(requestAnimationFrame);

    // Nettoie et enlève d’éventuelles validations personnalisées
    if (email) {
      email.value = (email.value || '').trim();
      email.setCustomValidity('');
    }
    if (password) {
      password.value = (password.value || '').trim();
      password.setCustomValidity('');
    }

    form.classList.add('was-validated');

    // Utilise reportValidity() pour un retour natif fiable
    if (!form.reportValidity()) return;

    // Lock UI
    submitBtn.disabled = true;
    btnText.classList.add('d-none');
    btnSpin.classList.remove('d-none');

    const formData = new FormData(form);

    let didSucceed = false;

    try {
      const res = await fetch(location.href, {
        method: 'POST',
        body: formData,
        headers: { 'X-Requested-With': 'XMLHttpRequest' },
        credentials: 'same-origin'
      });
      const data = await res.json();

      if (res.ok && data.success) {
        didSucceed = true;
        form.classList.remove('was-validated');
        submitBtn.disabled = false;
        btnText.classList.remove('d-none');
        btnSpin.classList.add('d-none');
        window.location.assign(data.redirect || 'index.php');
        return;
      }
      throw new Error(data.message || 'Email ou mot de passe incorrect.');
    } catch (err) {
      if (window.Swal) {
        Swal.fire({
          icon: 'error',
          title: 'Échec de connexion',
          text: err.message || 'Erreur de connexion.',
          confirmButtonText: 'Réessayer'
        });
      } else {
        alert(err.message || 'Erreur de connexion.');
      }
    } finally {
      if (!didSucceed) {
        submitBtn.disabled = false;
        btnText.classList.remove('d-none');
        btnSpin.classList.add('d-none');
        if (password) {
          password.value = '';
          password.focus();
        }
      }
    }
  });
});
