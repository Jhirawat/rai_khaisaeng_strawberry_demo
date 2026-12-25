(function(){
  const body = document.body;
  const adminBtn = document.querySelector('[data-admin-sidebar-toggle]');
  const adminBackdrop = document.querySelector('[data-admin-sidebar-backdrop]');
  if(adminBtn){
    adminBtn.addEventListener('click', () => body.classList.toggle('admin-sidebar-open'));
  }
  if(adminBackdrop){
    adminBackdrop.addEventListener('click', () => body.classList.remove('admin-sidebar-open'));
  }
  document.addEventListener('keydown', (e)=>{ if(e.key === 'Escape') body.classList.remove('admin-sidebar-open'); });
})();
