/* Shared UI interactions. This file does NOT send credentials, query real results, or save data. */
(() => {
 'use strict';
 const $ = (q, root = document) => root.querySelector(q);
 const $$ = (q, root = document) => Array.from(root.querySelectorAll(q));
 let toastTimer;
 function toast(msg){
   const el = $('#toast'); if(!el)return;
   el.textContent=msg; el.classList.add('show');
   clearTimeout(toastTimer); toastTimer=setTimeout(()=>el.classList.remove('show'),4300);
 }
 const publicButton = $('[data-public-menu]');
 const publicNav = $('#public-nav');
 function closePublicMenu(){
   publicNav?.classList.remove('open');
   publicButton?.setAttribute('aria-expanded','false');
 }
 publicButton?.addEventListener('click',()=>{
   const open=publicNav?.classList.toggle('open');
   publicButton.setAttribute('aria-expanded',String(Boolean(open)));
 });
 $$('#public-nav a').forEach(link=>link.addEventListener('click',closePublicMenu));
 const sidebar=$('#sidebar');
 const sidebarButton=$('[data-menu-toggle]');
 const scrim=$('[data-menu-close]');
 function closeSidebar(){
   sidebar?.classList.remove('open'); scrim?.classList.remove('show');
   sidebarButton?.setAttribute('aria-expanded','false');
 }
 sidebarButton?.addEventListener('click',()=>{
   sidebar?.classList.add('open'); scrim?.classList.add('show');
   sidebarButton.setAttribute('aria-expanded','true');
   sidebar?.querySelector('a')?.focus();
 });
 scrim?.addEventListener('click',closeSidebar);
 const support=$('.support-menu');
 support?.querySelectorAll('a').forEach(link=>link.addEventListener('click',()=>support.open=false));
 document.addEventListener('click',ev=>{ if(support && !support.contains(ev.target))support.open=false; });
 document.addEventListener('keydown',ev=>{
   if(ev.key==='Escape'){
     if(support?.open){ support.open=false; support.querySelector('summary')?.focus(); }
     if(publicNav?.classList.contains('open')){ closePublicMenu(); publicButton?.focus(); }
     if(sidebar?.classList.contains('open')){ closeSidebar(); sidebarButton?.focus(); }
   }
 });
 const desktop=window.matchMedia('(min-width: 1051px)');
 desktop.addEventListener('change',()=>{closePublicMenu();closeSidebar();});
 // Login student/admin tabs
 $$('[data-login-tab]').forEach(tab=>tab.addEventListener('click',()=>{
   const which=tab.dataset.loginTab;
   $$('[data-login-tab]').forEach(t=>{const active=t===tab;t.classList.toggle('active',active);t.setAttribute('aria-selected',String(active));});
   ['student','admin'].forEach(t=>{const el=$('#'+t+'-panel');if(el)el.hidden=t!==which;});
 }));
 // Quản trị tài khoản: chọn vai trò Học sinh thì nhập mã thí sinh, vai trò khác thì chọn cán bộ liên kết
 $$('[data-acc-role]').forEach(sel=>{
   const form=sel.closest('form');
   const sync=()=>{const hs=sel.value==='HOC_SINH';form.querySelectorAll('[data-acc-link]').forEach(el=>{el.hidden=(el.dataset.accLink==='student')!==hs;});};
   sel.addEventListener('change',sync);sync();
 });
 // Tài khoản dùng thử: chuyển đúng tab, điền tên đăng nhập + mật khẩu, đưa con trỏ tới nút Đăng nhập
 $$('[data-demo-login]').forEach(btn=>btn.addEventListener('click',()=>{
   const which=btn.dataset.demoLogin;
   const tab=$('[data-login-tab="'+which+'"]');if(tab)tab.click();
   const user=document.getElementById(which+'-user'),pass=document.getElementById(which+'-password');
   if(user)user.value=btn.dataset.user;if(pass)pass.value=btn.dataset.pass;
   const submit=$('#'+which+'-panel button[type="submit"]');if(submit)submit.focus();
 }));
 $$('[data-toggle-password]').forEach(btn=>btn.addEventListener('click',()=>{
   const input=document.getElementById(btn.dataset.togglePassword);
   if(input){input.type=input.type==='password'?'text':'password';btn.setAttribute('aria-label',input.type==='password'?'Hiện mật khẩu':'Ẩn mật khẩu');}
 }));
 // Frontend table filtering
 $('[data-table-search]')?.addEventListener('input',ev=>{
   const query=ev.target.value.trim().toLocaleLowerCase('vi');
   $$('[data-search-row]').forEach(row=>{row.hidden=!row.textContent.toLocaleLowerCase('vi').includes(query);});
 });
 // School list filtering
 let currentRegion='all';
 function filterSchools(){
   const q=($('[data-school-search]')?.value||'').trim().toLocaleLowerCase('vi');let visible=0;
   $$('[data-school-item]').forEach(item=>{
     const year=$('[data-school-year]')?.value||'all';
     const matchesRegion=currentRegion==='all'||item.dataset.region===currentRegion;
     const matchesYear=year==='all'||item.dataset.year===year;
     const matchesQuery=item.textContent.toLocaleLowerCase('vi').includes(q);
     const show=matchesRegion&&matchesYear&&matchesQuery; item.hidden=!show; if(show)visible++;
   }); const empty=$('#school-empty'); if(empty)empty.hidden=visible!==0;
   const count=$('[data-school-count]'); if(count)count.textContent=`${visible} trường`;
 }
 $$('[data-school-filter]').forEach(btn=>btn.addEventListener('click',()=>{
   currentRegion=btn.dataset.schoolFilter;
   $$('[data-school-filter]').forEach(el=>{const active=el===btn;el.classList.toggle('active',active);el.setAttribute('aria-pressed',String(active));});
   filterSchools();
 }));
 $('[data-school-search]')?.addEventListener('input',filterSchools);
 $('[data-school-year]')?.addEventListener('change',filterSchools);
 const schoolDirectory=$('[data-school-directory]');
 if(schoolDirectory){
   fetch(schoolDirectory.dataset.schoolsApi,{headers:{Accept:'application/json'}})
     .then(async response=>{
       const payload=await response.json();
       if(!response.ok||payload.success!==true||!Array.isArray(payload.data))throw new Error('School API unavailable');
       const body=$('[data-school-body]',schoolDirectory); if(!body)return;
       body.replaceChildren(...payload.data.map(school=>{
         const row=document.createElement('tr');row.dataset.schoolItem='';row.dataset.region=String(school.region??'');row.dataset.year=school.year==null?'':String(school.year);
         const code=document.createElement('td');const tag=document.createElement('span');tag.className='code-tag';tag.textContent=String(school.id??'');code.append(tag);
         const name=document.createElement('th');name.scope='row';name.textContent=String(school.name??'');
         const region=document.createElement('td');region.textContent=String(school.region??'');
         const yearCell=document.createElement('td');yearCell.textContent=school.year==null?'—':String(school.year);
         const quota=document.createElement('td');quota.append(document.createTextNode(String(school.quota??0)+' '));const unit=document.createElement('small');unit.textContent='học sinh';quota.append(unit);
         row.append(code,name,region,yearCell,quota);return row;
       }));
       filterSchools();
     })
     .catch(()=>{/* Keep the rows rendered by PHP if the request fails. */});
 }
 $$('[data-api-try]').forEach(button=>button.addEventListener('click',async()=>{
   const card=button.closest('[data-api-card]');if(!card)return;const output=$('[data-api-output]',card);if(!output)return;
   let endpoint=card.dataset.apiEndpoint||'';
   $$('[data-api-param]',card).forEach(input=>{endpoint=endpoint.replace('{'+input.dataset.apiParam+'}',encodeURIComponent(input.value.trim()));});
   button.disabled=true;output.textContent='Đang gửi yêu cầu…';
   try{
     const response=await fetch(endpoint,{headers:{Accept:'application/json'},credentials:'same-origin'});
     const payload=await response.json();output.textContent=`HTTP ${response.status}\n`+JSON.stringify(payload,null,2);
   }catch(error){output.textContent='Không thể gọi API. Kiểm tra Apache, mod_rewrite và kết nối database.';}
   finally{button.disabled=false;}
 }));
 $$('[data-student-print]').forEach(button=>button.addEventListener('click',()=>window.print()));
 $$('[data-student-dialog-open]').forEach(button=>button.addEventListener('click',()=>{
   const dialog=document.getElementById(button.dataset.studentDialogOpen);
   if(dialog instanceof HTMLDialogElement && !dialog.open){dialog.showModal();document.body.classList.add('student-dialog-open');}
 }));
 $$('.student-dialog').forEach(dialog=>{
   dialog.querySelector('[data-student-dialog-close]')?.addEventListener('click',()=>dialog.close());
   dialog.addEventListener('click',ev=>{const rect=dialog.getBoundingClientRect();if(ev.target===dialog && (ev.clientX<rect.left || ev.clientX>rect.right || ev.clientY<rect.top || ev.clientY>rect.bottom))dialog.close();});
   dialog.addEventListener('close',()=>{if(!document.querySelector('.student-dialog[open]'))document.body.classList.remove('student-dialog-open');});
 });
 const studentDefaultAvatar=$('[data-student-default-avatar]');
 const studentGender=$('#profile-gender');
 if(studentDefaultAvatar && studentGender){
   const syncStudentAvatar=()=>{
     const kind=studentGender.value==='Nam'?'male':studentGender.value==='Nữ'?'female':'neutral';
     studentDefaultAvatar.src=studentDefaultAvatar.dataset['avatar'+kind[0].toUpperCase()+kind.slice(1)];
     studentDefaultAvatar.alt=kind==='male'?'Ảnh đại diện nam':kind==='female'?'Ảnh đại diện nữ':'Ảnh đại diện học sinh';
   };
   studentGender.addEventListener('change',syncStudentAvatar);
   syncStudentAvatar();
 }

  // UC01: Xem thông tin tuyển sinh lớp 10 - Live filter & interactions
  const admissionSearchInput = $('[data-admission-live-search]');
  const admissionContainer = $('[data-admission-container]');
  if (admissionContainer) {
    let activeRegion = admissionContainer.dataset.activeRegion || 'all';
    let activeSchool = 'all';

    function runAdmissionFilter() {
      const q = (admissionSearchInput?.value || '').trim().toLocaleLowerCase('vi');
      let visibleCount = 0;
      let totalQuota = 0;

      $$('[data-admission-item]', admissionContainer).forEach(item => {
        const itemRegion = item.dataset.region || '';
        const itemSchool = item.dataset.school || '';
        const itemText = item.textContent.toLocaleLowerCase('vi');

        const matchRegion = activeRegion === 'all' || itemRegion === activeRegion;
        const matchSchool = activeSchool === 'all' || itemSchool === activeSchool;
        const matchSearch = q === '' || itemText.includes(q);

        const isVisible = matchRegion && matchSchool && matchSearch;
        item.hidden = !isVisible;
        if (isVisible) {
          visibleCount++;
          totalQuota += parseInt(item.dataset.quota || '0', 10);
        }
      });

      const countEl = $('[data-admission-count]', admissionContainer);
      if (countEl) countEl.textContent = countEl.dataset.countFormat === 'number' ? String(visibleCount) : `${visibleCount} trường THPT`;

      const quotaEl = $('[data-admission-total-quota]', admissionContainer);
      if (quotaEl) quotaEl.textContent = totalQuota.toLocaleString('vi-VN');

      const notFoundPanel = $('#admission-notfound-client');
      if (notFoundPanel) {
        notFoundPanel.hidden = visibleCount > 0;
        const queryDisplay = notFoundPanel.querySelector('[data-search-keyword-display]');
        if (queryDisplay) queryDisplay.textContent = q || 'bộ lọc đã chọn';
      }

      const resultsGrid = $('[data-admission-grid]', admissionContainer);
      if (resultsGrid) resultsGrid.hidden = visibleCount === 0;
      const resultsTable = $('[data-admission-table-wrap]', admissionContainer);
      if (resultsTable) resultsTable.hidden = visibleCount === 0;
    }

    admissionSearchInput?.addEventListener('input', runAdmissionFilter);
    const admFilterToggle = $('[data-adm-filter-toggle]', admissionContainer);
    admFilterToggle?.addEventListener('click', () => {
      const panel = document.getElementById(admFilterToggle.getAttribute('aria-controls'));
      if (!panel) return;
      panel.hidden = !panel.hidden;
      admFilterToggle.setAttribute('aria-expanded', String(!panel.hidden));
    });
    $$('[data-admission-item]', admissionContainer).forEach(card => {
      const opener = card.querySelector('[data-student-dialog-open]');
      if (!opener || card.tagName !== 'ARTICLE') return;
      card.addEventListener('click', ev => { if (!ev.target.closest('button,a')) opener.click(); });
    });

    $$('[data-region-filter-btn]').forEach(btn => {
      btn.addEventListener('click', (ev) => {
        ev.preventDefault();
        activeRegion = btn.dataset.regionFilterBtn;
        $$('[data-region-filter-btn]').forEach(b => {
          const isActive = b === btn;
          b.classList.toggle('active', isActive);
          b.setAttribute('aria-pressed', String(isActive));
        });
        runAdmissionFilter();
      });
    });

    const schoolSelect = $('[data-school-select-filter]');
    schoolSelect?.addEventListener('change', () => {
      activeSchool = schoolSelect.value;
      runAdmissionFilter();
    });

    $$('[data-reset-search-btn]').forEach(btn => {
      btn.addEventListener('click', () => {
        if (admissionSearchInput) {
          admissionSearchInput.value = '';
          admissionSearchInput.focus();
        }
        activeRegion = 'all';
        activeSchool = 'all';
        if (schoolSelect) schoolSelect.value = 'all';
        $$('[data-region-filter-btn]').forEach(b => {
          const isAll = b.dataset.regionFilterBtn === 'all';
          b.classList.toggle('active', isAll);
          b.setAttribute('aria-pressed', String(isAll));
        });
        runAdmissionFilter();
      });
    });
  }
})();
// Form lọc tự gửi khi đổi lựa chọn (vd: năm tuyển sinh ở trang Công bố điểm thi).
document.querySelectorAll('form[data-auto-submit] select').forEach((sel) => {
  sel.addEventListener('change', () => sel.form.requestSubmit ? sel.form.requestSubmit() : sel.form.submit());
});
