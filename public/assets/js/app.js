document.addEventListener('DOMContentLoaded', () => {
  const sidebar = document.getElementById('sidebar');
  const backdrop = document.getElementById('sidebarBackdrop');
  const toggle = document.getElementById('sidebarToggle');
  const closeSidebar = () => { sidebar?.classList.remove('show'); backdrop?.classList.remove('show'); };
  toggle?.addEventListener('click', () => { sidebar?.classList.toggle('show'); backdrop?.classList.toggle('show'); });
  backdrop?.addEventListener('click', closeSidebar);
  document.querySelectorAll('[data-confirm]').forEach(el => el.addEventListener('click', event => {
    if (!confirm(el.dataset.confirm || 'از انجام عملیات مطمئن هستید؟')) event.preventDefault();
  }));
  document.querySelectorAll('input[name="quantity"], input[name="unit_price"], input[name="discount"], [data-money]').forEach(input => {
    input.addEventListener('blur', () => {
      const persian = '۰۱۲۳۴۵۶۷۸۹', arabic = '٠١٢٣٤٥٦٧٨٩';
      input.value = input.value.replace(/[۰-۹]/g, d => persian.indexOf(d)).replace(/[٠-٩]/g, d => arabic.indexOf(d)).replace(/[٬,\s]/g, '');
    });
  });
});
function dkMoney(value){return new Intl.NumberFormat('fa-IR').format(Math.trunc(Number(value)||0))+' تومان';}
function dkChart(id,type,labels,datasets,options={}){const el=document.getElementById(id);if(!el)return;new Chart(el,{type,data:{labels,datasets},options:Object.assign({responsive:true,maintainAspectRatio:false,plugins:{legend:{labels:{font:{family:'Vazirmatn'}}}},scales:type==='pie'||type==='doughnut'?{}:{x:{ticks:{font:{family:'Vazirmatn'}}},y:{ticks:{font:{family:'Vazirmatn'},callback:v=>new Intl.NumberFormat('fa-IR').format(v)}}}},options)});}
