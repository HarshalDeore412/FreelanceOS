document.addEventListener('DOMContentLoaded',()=>{
  document.querySelectorAll('[data-confirm]').forEach(el=>el.addEventListener('click',event=>{
    if(!confirm(el.dataset.confirm||'Are you sure?')) event.preventDefault();
  }));

  const openModal = id => {
    const modal=document.getElementById(id);
    if(!modal) return;
    modal.classList.add('is-open');
    modal.setAttribute('aria-hidden','false');
    document.body.classList.add('modal-open');
    const focusable=modal.querySelector('input:not([type="hidden"]),select,textarea,button');
    if(focusable) focusable.focus();
  };
  const closeModal = modal => {
    if(!modal) return;
    modal.classList.remove('is-open');
    modal.setAttribute('aria-hidden','true');
    if(!document.querySelector('.modal-backdrop.is-open')) document.body.classList.remove('modal-open');
  };

  document.querySelectorAll('[data-modal-open]').forEach(button=>{
    button.addEventListener('click',()=>openModal(button.dataset.modalOpen));
  });
  document.querySelectorAll('[data-modal-close]').forEach(button=>{
    button.addEventListener('click',()=>closeModal(button.closest('.modal-backdrop')));
  });
  document.querySelectorAll('.modal-backdrop').forEach(modal=>{
    modal.addEventListener('click',event=>{
      if(event.target===modal) closeModal(modal);
    });
  });
  document.addEventListener('keydown',event=>{
    if(event.key==='Escape') closeModal(document.querySelector('.modal-backdrop.is-open'));
  });
});