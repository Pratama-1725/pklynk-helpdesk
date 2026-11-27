/* PKLynk Helpdesk - interaksi ringan (tanpa library) */
(() => {
  'use strict';

  // ---- Sidebar (mobile) ----
  const sidebar = document.getElementById('sidebar');
  const overlay = document.getElementById('sidebarOverlay');
  const toggle  = document.getElementById('sidebarToggle');

  const setSidebar = (open) => {
    if (!sidebar) return;
    sidebar.classList.toggle('is-open', open);
    overlay?.classList.toggle('is-visible', open);
    toggle?.setAttribute('aria-expanded', String(open));
    document.body.classList.toggle('no-scroll', open);
  };
  toggle?.addEventListener('click', () => setSidebar(!sidebar.classList.contains('is-open')));
  overlay?.addEventListener('click', () => setSidebar(false));

  // ---- Dropdown menu ----
  const closeDropdowns = () => {
    document.querySelectorAll('.dropdown-menu').forEach((m) => {
      m.hidden = true;
      m.parentElement.querySelector('[data-dropdown]')?.setAttribute('aria-expanded', 'false');
    });
  };
  document.querySelectorAll('[data-dropdown]').forEach((btn) => {
    const menu = btn.parentElement.querySelector('.dropdown-menu');
    btn.addEventListener('click', (e) => {
      e.stopPropagation();
      const willOpen = menu.hidden;
      closeDropdowns();
      menu.hidden = !willOpen;
      btn.setAttribute('aria-expanded', String(willOpen));
    });
  });
  document.addEventListener('click', closeDropdowns);
  document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape') { closeDropdowns(); setSidebar(false); }
  });

  // ---- Tampilkan / sembunyikan password ----
  document.querySelectorAll('[data-toggle-password]').forEach((btn) => {
    btn.addEventListener('click', () => {
      const input = document.getElementById(btn.dataset.togglePassword);
      if (!input) return;
      const show = input.type === 'password';
      input.type = show ? 'text' : 'password';
      btn.textContent = show ? 'Sembunyikan' : 'Tampilkan';
    });
  });

  // ---- Alert sukses hilang otomatis ----
  document.querySelectorAll('.alert[data-dismiss]').forEach((el) => {
    setTimeout(() => {
      el.classList.add('is-hiding');
      setTimeout(() => el.remove(), 300);
    }, 6000);
  });

  // ---- Prioritas otomatis mengikuti kategori (form buat tiket) ----
  document.querySelectorAll('select[data-sync-priority]').forEach((sel) => {
    const target = document.getElementById(sel.dataset.syncPriority);
    sel.addEventListener('change', () => {
      const p = sel.selectedOptions[0] ? sel.selectedOptions[0].dataset.priority : '';
      if (p && target) target.value = p;
    });
  });

  // ---- Panel isian sesuai role (form pengguna) ----
  document.querySelectorAll('[data-role-switch]').forEach((sel) => {
    const apply = () => {
      const v = sel.selectedOptions[0] ? sel.selectedOptions[0].dataset.role : '';
      document.querySelectorAll('.role-panel').forEach((p) => { p.hidden = p.dataset.role !== v; });
    };
    sel.addEventListener('change', apply);
    apply();
  });

  // ---- Tombol cetak ----
  document.querySelectorAll('[data-print]').forEach((b) => b.addEventListener('click', () => window.print()));

  // ---- Konfirmasi: <form data-confirm="Yakin?"> ----
  document.addEventListener('submit', (e) => {
    const msg = e.target.dataset ? e.target.dataset.confirm : null;
    if (msg && !window.confirm(msg)) e.preventDefault();
  });

  // ---- Aktifkan lagi tombol saat halaman dipulihkan lewat tombol Back ----
  window.addEventListener('pageshow', (e) => {
    if (e.persisted) document.querySelectorAll('button[type=submit]').forEach((b) => { b.disabled = false; });
  });

  // ---- Cegah kirim ganda pada tombol submit ----
  document.querySelectorAll('form').forEach((form) => {
    form.addEventListener('submit', () => {
      if (form.dataset.confirm) return;
      setTimeout(() => form.querySelectorAll('button[type=submit]').forEach((b) => { b.disabled = true; }), 0);
    });
  });
})();
