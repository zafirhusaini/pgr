document.addEventListener('submit', event => {
  const message=event.target.dataset.confirm;
  if(message && !window.confirm(message)) event.preventDefault();
});
document.querySelector('[name=photo]')?.addEventListener('change',event=>{
  const file=event.target.files[0]; if(!file)return;
  const image=document.querySelector('#photo-preview'); image.src=URL.createObjectURL(file); image.hidden=false;
});
document.querySelector('#rental-dates')?.addEventListener('change',event=>{
  const form=event.currentTarget;
  form.due.min=form.pickup.value;
  if(form.due.value<form.pickup.value) form.due.value=form.pickup.value;
  if(form.checkValidity()) form.requestSubmit();
});
const toggle=document.querySelector('#toggle');
const side=document.querySelector('#side');
const mobileMenu=window.matchMedia('(max-width:800px)');
if(toggle){
  const update=()=>{side.inert=mobileMenu.matches&&!side.classList.contains('open');toggle.setAttribute('aria-expanded',String(mobileMenu.matches?side.classList.contains('open'):!side.classList.contains('collapsed')));};
  toggle.addEventListener('click',()=>{side.classList.toggle(mobileMenu.matches?'open':'collapsed');update();});
  const close=()=>{side.classList.remove('open');update();};
  document.addEventListener('click',e=>{if(!side.contains(e.target)&&!toggle.contains(e.target))close();});
  document.addEventListener('keydown',e=>{if(e.key==='Escape'){close();toggle.focus();}});
  mobileMenu.addEventListener('change',close);update();
}
for (const button of document.querySelectorAll('[data-show]')) {
  button.addEventListener('click', () => {
    const input = document.getElementById(button.dataset.show);
    input.type = input.type === 'password' ? 'text' : 'password';
    button.textContent = input.type === 'password' ? 'Show' : 'Hide';
  });
}

for (const form of document.querySelectorAll('[data-dates]')) {
  const {pickup, due, quantity} = form.elements;
  function refresh() {
    due.min = pickup.value;
    if (due.value < pickup.value) due.value = pickup.value;
    if (!form.dataset.estimate) return;
    const days = Math.max(1, (due.valueAsNumber - pickup.valueAsNumber) / 86400000);
    const output = form.querySelector('output');
    output.textContent = '';
    if (!Number.isInteger(days) || !quantity.validity.valid) return;
    const cents = BigInt(days) * BigInt(quantity.valueAsNumber) * BigInt(form.dataset.estimate);
    output.textContent = cents > 999999999999n ? 'Over limit'
      : 'Estimate RM ' + cents / 100n + '.' + String(cents % 100n).padStart(2,'0');
  }
  refresh();
  form.addEventListener('input', event => {
    refresh();
    if (form.dataset.estimate && event.target !== quantity) {
      form.querySelector('[data-stock]').textContent = 'Dates changed. Check availability again.';
    }
  });
}

const checkout = document.querySelector('[data-days]');
if (checkout) {
  const lines = document.querySelectorAll('[data-rate]');
  const money = cents => cents > 999999999999n ? 'Over limit'
    : cents / 100n + '.' + String(cents % 100n).padStart(2,'0');
  const review = () => {
    checkout.querySelector('button').disabled = true;
    checkout.querySelector('[role=status]').textContent = 'Apply your changes before confirming.';
  };
  document.querySelector('#rental-dates').addEventListener('input', review);
  for (const form of lines) form.addEventListener('input', () => {
    review();
    let sum = 0n;
    for (const line of lines) {
      const input = line.querySelector('input[name=quantity]');
      const cents = BigInt(line.dataset.rate) * BigInt(checkout.dataset.days) * BigInt(input.validity.valid ? input.valueAsNumber : 0);
      sum += cents;
      line.closest('article').querySelector('output').textContent = money(cents);
    }
    checkout.querySelector('output').textContent = money(sum);
  });
  checkout.addEventListener('submit', event => {
    queueMicrotask(() => {
      if (!event.defaultPrevented) checkout.querySelector('button').disabled = true;
    });
  });
}

const publicNav = document.querySelector('#public-nav');
if (publicNav) {
  publicNav.addEventListener('shown.bs.collapse', () => publicNav.querySelector('a').focus());
  document.addEventListener('keydown', event => {
    if (event.key === 'Escape' && publicNav.classList.contains('show')) {
      bootstrap.Collapse.getInstance(publicNav).hide();
      document.querySelector('.menu').focus();
    }
  });
}
