jQuery(function($){
  const T=UAMM.i18n||{};
  const notice=(msg,bad)=>{const el=$('#uamm-notice');el.text(msg).toggleClass('is-error',!!bad).addClass('is-visible');setTimeout(()=>el.removeClass('is-visible'),6000);};
  const selected=()=>$('.uamm-check:checked').map(function(){return parseInt(this.value,10)}).get();
  $('#uamm-select-all').on('change',function(){$('.uamm-check').prop('checked',this.checked);});
  $('#uamm-create-folder').on('click',function(e){e.preventDefault();const name=$('#uamm-folder-name').val().trim();if(!name){notice(T.enterFolder||'Вкажіть назву папки.',true);return;}request('create_folder',{name,parent:$('#uamm-folder-parent').val()||0}).done(r=>{notice(r.data?.message||T.done||'Готово');if(r.success)setTimeout(()=>location.reload(),700);});});
  $('#uamm-create-templates').on('click',function(e){e.preventDefault();const b=$(this);b.prop('disabled',true);request('create_templates',{}).done(r=>{notice(r.data?.message||T.done||'Готово',!r.success);if(r.success)setTimeout(()=>location.reload(),800);}).always(()=>b.prop('disabled',false));});
  $('[data-action]').on('click',function(e){e.preventDefault();const btn=$(this),action=btn.data('action');if(action==='delete'&&!confirm(UAMM.confirmDelete))return;const payload={id:btn.data('id'),ids:action==='quarantine'?selected():[]};if(action==='rename'||action==='rename_folder'){const name=prompt(action==='rename_folder'?(T.newFolderName||'Нова назва папки:'):(T.newFileName||'Нова назва файлу (з розширенням або без):'));if(!name)return;payload.name=name;}request(action,payload).done(r=>{notice(r.data?.message||T.done||'Готово',!r.success);if(r.success)setTimeout(()=>location.reload(),800);});});
  $('#uamm-move').on('click',function(){const folder=$('#uamm-move-folder').val(),ids=selected();if(!ids.length||!folder){notice(T.selectFilesFolder||'Оберіть файли та папку.',true);return;}request('move',{folder,ids}).done(r=>{notice(r.data?.message||'Готово',!r.success);if(r.success)setTimeout(()=>location.reload(),800);});});
  $('#uamm-scan-unused').on('click',function(){const b=$(this);b.prop('disabled',true).text(UAMM.working);request('scan_unused',{}).done(r=>{const out=$('#uamm-scan-result');out.empty();if(!r.success){out.text(r.data?.message||T.moveError||'Помилка');return;}out.append($('<p>').text(r.data.message));if(r.data.items?.length){const ul=$('<ul>');r.data.items.forEach(x=>ul.append($('<li>').text(x.title+' — '+x.url)));out.append(ul);} }).always(()=>b.prop('disabled',false).text(T.scanUnused||'Знайти можливі невикористовувані'));});
  $('#uamm-scan-duplicates').on('click',function(e){e.preventDefault();const b=$(this),out=$('#uamm-duplicates-result');b.prop('disabled',true);out.empty().text(T.hashScan||'Перевірка файлів за SHA-256…');request('scan_duplicates',{}).done(r=>{out.empty();if(!r.success){out.text(r.data?.message||T.scanError||'Помилка сканування');return;}out.append($('<p>').text(r.data.message));const groups=r.data.groups||[];if(!groups.length){out.append($('<p>').text(T.noDuplicates||'Однакових зображень не знайдено.'));return;}const list=$('<ol>');groups.forEach(g=>{const items=g.items||[],main=items[0],dupes=items.slice(1).map(x=>x.id);const li=$('<li>');li.append($('<p>').text((T.primary||'Основний файл: ')+main.file+' (ID '+main.id+'). '+(T.duplicates||'Дублікати: ')+items.slice(1).map(x=>x.file+' (ID '+x.id+')').join(', ')));if(dupes.length)li.append($('<button type="button" class="button uamm-quarantine-dupes">').text((T.quarantineDuplicates||'Перемістити дублікати до карантину')).attr('data-ids',dupes.join(',')));list.append(li);});out.append(list);}).always(()=>b.prop('disabled',false));});
  $(document).on('click','.uamm-quarantine-dupes',function(){const ids=String($(this).attr('data-ids')||'').split(',').map(Number).filter(Boolean);if(!ids.length||!confirm((T.confirmDuplicates||'Перемістити ці дублікати до кошика WordPress? Перевірте, що вони не потрібні окремо.')))return;const b=$(this);b.prop('disabled',true);request('quarantine',{ids}).done(r=>{notice(r.data?.message||'Готово',!r.success);if(r.success)b.closest('li').remove();}).always(()=>b.prop('disabled',false));});
  if($('#uamm-optimizer-status').length){request('optimizer_status',{}).done(r=>$('#uamm-optimizer-status').text(r.data?.message||T.optimizerUnavailable||'Статус недоступний'));}
  $('#uamm-optimize-start').on('click',function(e){
    e.preventDefault();
    if(!confirm(T.confirmOptimize||'Перед оптимізацією створіть ZIP-резервну копію uploads. Продовжити?'))return;
    const button=$(this);button.prop('disabled',true).text(T.prepare||'Підготовка…');
    $('#uamm-optimize-progress').prop('hidden',false);$('#uamm-progress-bar').css('width','0%');$('#uamm-progress-text').text(T.prepareFiles||'Підготовка списку файлів…');$('#uamm-optimize-stats').empty();
    request('optimize_start',{}).done(r=>{
      if(!r.success){$('#uamm-progress-text').text(r.data?.message||T.startFailed||'Не вдалося запустити оптимізацію');button.prop('disabled',false).text(T.startOptimize||'Запустити lossless-оптимізацію');return;}
      const before=Number(r.data.bytes_before||0),total=Number(r.data.total||0);
      $('#uamm-progress-text').text('0 / '+total+' '+(T.fileCount||'файлів'));
      const step=offset=>request('optimize_step',{offset}).done(x=>{
        if(!x.success){$('#uamm-progress-text').text(x.data?.message||T.optimizationError||'Помилка оптимізації');button.prop('disabled',false).text(T.startOptimize||'Запустити lossless-оптимізацію');return;}
        const p=Number(x.data.percent||0),saved=Number(x.data.saved||0);
        $('#uamm-progress-bar').css('width',p+'%');
        $('#uamm-progress-text').text(x.data.processed+' / '+x.data.total+' '+(T.fileCount||'файлів')+' · '+p+'%');
        if(x.data.done){
          $('#uamm-progress-text').text(x.data.message);
          $('#uamm-optimize-stats').text((T.before||'Було: ')+formatBytes(before)+' · '+(T.after||'Стало: ')+formatBytes(Math.max(0,before-saved))+' · '+(T.saved||'Заощаджено: ')+formatBytes(saved));
          button.prop('disabled',false).text('Запустити lossless-оптимізацію');
        }else step(x.data.next);
      }).fail(()=>{button.prop('disabled',false).text('Запустити lossless-оптимізацію');$('#uamm-progress-text').text((T.connectionError||'Помилка зв’язку із сервером. Запустіть оптимізацію повторно.'));});
      step(0);
    }).fail(()=>{button.prop('disabled',false).text('Запустити lossless-оптимізацію');});
  });
  function formatBytes(bytes){if(!bytes)return '0 '+(T.bytes||'Б');const units=[T.bytes||'Б',T.kb||'КБ',T.mb||'МБ',T.gb||'ГБ'];let i=0,n=bytes;while(n>=1024&&i<units.length-1){n/=1024;i++;}return n.toFixed(2)+' '+units[i];}
  function request(action,data){return $.post(UAMM.ajax,Object.assign({action:'uamm_action',do:action,nonce:UAMM.nonce},data)).fail(xhr=>notice(xhr.responseJSON?.data?.message||T.requestError||'Помилка запиту.',true));}
});
/* Safe media review and quarantine workflow. */
jQuery(function($){
  const esc = value => String(value == null ? '' : value).replace(/[&<>"']/g, ch => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;'}[ch]));
  const fmt = bytes => {
    let n = Math.max(0, Number(bytes)||0), units=['Б','КБ','МБ','ГБ','ТБ'], i=0;
    while(n>=1024 && i<units.length-1){n/=1024;i++;}
    return (i===0?String(Math.round(n)):n.toFixed(2))+' '+units[i];
  };
  const cleanupRequest = (action, data={}) => $.post(UAMM.ajax, Object.assign({
    action:'uamm_cleanup', cleanup_action:action, nonce:UAMM.nonce
  }, data));
  const report = (box, message, bad=false) => {
    box.find('.uamm-cleanup-message').remove();
    box.prepend($('<p class="uamm-cleanup-message">').text(message).css({padding:'10px',background:bad?'#fbeaea':'#edf7ed',borderLeft:'4px solid '+(bad?'#b32d2e':'#16803c')}));
  };
  const toolbar = (type, totalBytes, count) => '<div class="uamm-cleanup-toolbar"><label><input type="checkbox" class="uamm-cleanup-select-all" checked> Вибрати всі безпечні файли</label><span class="uamm-cleanup-summary">Вибрано: '+count+' · Обсяг: '+fmt(totalBytes)+'</span><button type="button" class="button button-primary uamm-cleanup-quarantine" data-type="'+type+'">В карантин</button></div>';
  const selectedStats = box => {
    const checks=box.find('.uamm-cleanup-check:checked');
    let bytes=0; checks.each(function(){bytes+=Number($(this).data('bytes')||0);});
    box.find('.uamm-cleanup-summary').text('Вибрано: '+checks.length+' · Обсяг: '+fmt(bytes));
    box.find('.uamm-cleanup-quarantine').prop('disabled',checks.length===0);
  };
  const renderUnused = (box, data) => {
    box.empty().append($('<p>').text(data.message));
    const items=data.items||[];
    if(!items.length){box.append($('<p>').text('Можливих невикористовуваних файлів не знайдено.'));return;}
    box.append(toolbar('unused',data.bytes,items.length));
    const gallery=$('<div class="uamm-cleanup-gallery">');
    items.forEach(item=>{
      const image=item.thumb?'<a href="'+esc(item.url)+'" target="_blank" rel="noopener"><img loading="lazy" src="'+esc(item.thumb)+'" alt=""></a>':'<div class="uamm-cleanup-no-preview">Немає мініатюри</div>';
      gallery.append('<article class="uamm-cleanup-card">'+image+'<strong>'+esc(item.title)+'</strong><small>ID '+item.id+' · '+fmt(item.bytes)+'</small><small>'+esc(item.mime||'')+'</small><label><input class="uamm-cleanup-check" type="checkbox" value="'+item.id+'" data-bytes="'+item.bytes+'" checked> Перемістити в карантин</label></article>');
    });
    box.append(gallery);
    selectedStats(box);
  };
  const renderDuplicates = (box,data) => {
    box.empty().append($('<p>').text(data.message));
    const groups=data.groups||[];
    if(!groups.length){box.append($('<p>').text('Однакових зображень не знайдено.'));return;}
    const safeCount=(data.safe_ids||[]).length;
    box.append(toolbar('duplicates',data.safe_bytes||0,safeCount));
    const gallery=$('<div class="uamm-cleanup-gallery">');
    groups.forEach(group=>{
      const card=$('<article class="uamm-cleanup-card">');
      card.append($('<strong>').text('Група однакових файлів · '+group.items.length+' копій'));
      group.items.forEach(item=>{
        const pair=$('<div style="display:grid;grid-template-columns:62px minmax(0,1fr);gap:8px;align-items:center;margin:7px 0">');
        const pic=item.thumb?'<a href="'+esc(item.url)+'" target="_blank" rel="noopener"><img style="width:62px;height:58px" loading="lazy" src="'+esc(item.thumb)+'" alt=""></a>':'';
        pair.append(pic);
        const info=$('<div>');
        info.append($('<strong>').text(item.title||item.file));
        info.append($('<small>').text('ID '+item.id+' · '+fmt(item.bytes)));
        if(item.eligible){
          info.append($('<label>').append($('<input class="uam​​m-cleanup-check">').attr({type:'checkbox',value:item.id}).addClass('uamm-cleanup-check').attr('data-bytes',item.bytes).prop('checked',true)).append(document.createTextNode(' Дублікат — можна в карантин')));
        } else {
          info.append($('<small class="uamm-cleanup-protected">').text(item.referenced?'Прив’язаний до запису — захищено':'Основний файл групи — залишити'));
        }
        pair.append(info);card.append(pair);
      });
      gallery.append(card);
    });
    box.append(gallery);
    selectedStats(box);
    if(!safeCount) box.find('.uamm-cleanup-quarantine').prop('disabled',true);
  };
  const loadQuarantine = (target) => {
    const box=$(target); if(!box.length)return;
    cleanupRequest('get_quarantine').done(r=>{
      if(!r.success){box.text(r.data?.message||'Не вдалося завантажити карантин.');return;}
      const items=r.data.items||[];box.empty();
      if(!items.length){box.append($('<p>').text('Карантин порожній.'));return;}
      let bytes=items.reduce((sum,x)=>sum+Number(x.bytes||0),0);
      box.append('<div class="uamm-cleanup-toolbar"><label><input type="checkbox" class="uamm-q-select-all" checked> Вибрати всі</label><span class="uamm-q-summary">У карантині: '+items.length+' · Обсяг: '+fmt(bytes)+'</span><button type="button" class="button uamm-cleanup-q-restore">Відновити вибрані</button><button type="button" class="button button-link-delete uamm-cleanup-q-delete">Видалити вибрані назавжди</button></div>');
      const gallery=$('<div class="uamm-cleanup-gallery">');
      items.forEach(item=>{
        const image=item.thumb?'<a href="'+esc(item.url)+'" target="_blank" rel="noopener"><img loading="lazy" src="'+esc(item.thumb)+'" alt=""></a>':'';
        gallery.append('<article class="uamm-cleanup-card">'+image+'<strong>'+esc(item.title)+'</strong><small>ID '+item.id+' · '+fmt(item.bytes)+'</small><label><input class="uamm-cleanup-q-check" type="checkbox" value="'+item.id+'" data-bytes="'+item.bytes+'" checked> Вибрати</label></article>');
      });
      box.append(gallery);
      updateQStats(box);
    }).fail(()=>box.text('Помилка з’єднання під час завантаження карантину.'));
  };
  const updateQStats = box => {
    const checks=box.find('.uamm-cleanup-q-check:checked');let bytes=0;
    checks.each(function(){bytes+=Number($(this).data('bytes')||0);});
    box.find('.uamm-q-summary').text('Вибрано: '+checks.length+' · Обсяг: '+fmt(bytes));
    box.find('.uamm-cleanup-q-restore,.uamm-cleanup-q-delete').prop('disabled',checks.length===0);
  };
  $('#uamm-cleanup-scan-unused').on('click',function(){
    const button=$(this),box=$('#uamm-cleanup-unused-result');
    button.prop('disabled',true).text('Сканування…');box.empty().text('Перевіряю вкладення, записи та метадані…');
    cleanupRequest('scan_unused').done(r=>r.success?renderUnused(box,r.data):report(box,r.data?.message||'Помилка сканування.',true)).fail(()=>report(box,'Помилка зв’язку із сервером.',true)).always(()=>button.prop('disabled',false).text('Знайти можливі невикористовувані'));
  });
  $('#uamm-cleanup-scan-duplicates').on('click',function(){
    const button=$(this),box=$('#uamm-cleanup-duplicates-result');
    button.prop('disabled',true).text('Сканування…');box.empty().text('Порівнюю файли за SHA-256 та перевіряю прив’язки…');
    cleanupRequest('scan_duplicates').done(r=>r.success?renderDuplicates(box,r.data):report(box,r.data?.message||'Помилка сканування.',true)).fail(()=>report(box,'Помилка зв’язку із сервером.',true)).always(()=>button.prop('disabled',false).text('Знайти дублікати'));
  });
  $(document).on('change','.uamm-cleanup-select-all',function(){
    const box=$(this).closest('.uamm-cleanup-panel');box.find('.uamm-cleanup-check').prop('checked',this.checked);selectedStats(box);
  });
  $(document).on('change','.uamm-cleanup-check',function(){selectedStats($(this).closest('.uamm-cleanup-panel'));});
  $(document).on('click','.uamm-cleanup-quarantine',function(){
    const button=$(this),box=button.closest('.uamm-cleanup-panel'),ids=box.find('.uamm-cleanup-check:checked').map(function(){return Number(this.value);}).get();
    if(!ids.length)return;
    const type=button.data('type');
    if(!confirm('Перемістити '+ids.length+' файлів до карантину? Файли залишаться на диску, доки ви не видалите їх остаточно.'))return;
    button.prop('disabled',true);
    cleanupRequest(type==='duplicates'?'quarantine_duplicates':'quarantine_unused',{ids}).done(r=>{
      report(box,r.data?.message||'Операцію завершено.',!r.success);
      if(r.success){box.find('.uamm-cleanup-check').prop('checked',false);selectedStats(box);loadQuarantine('#uamm-cleanup-quarantine-result');}
    }).fail(()=>report(box,'Помилка запиту.',true)).always(()=>button.prop('disabled',false));
  });
  $(document).on('change','.uamm-q-select-all',function(){const box=$(this).closest('#uamm-cleanup-quarantine-result,#uamm-cleanup-quarantine-page');box.find('.uamm-cleanup-q-check').prop('checked',this.checked);updateQStats(box);});
  $(document).on('change','.uamm-cleanup-q-check',function(){updateQStats($(this).closest('#uamm-cleanup-quarantine-result,#uamm-cleanup-quarantine-page'));});
  $(document).on('click','.uamm-cleanup-q-restore,.uamm-cleanup-q-delete',function(){
    const button=$(this),box=button.closest('#uamm-cleanup-quarantine-result,#uamm-cleanup-quarantine-page');
    const ids=box.find('.uamm-cleanup-q-check:checked').map(function(){return Number(this.value);}).get();
    if(!ids.length)return;
    const action=button.hasClass('uamm-cleanup-q-restore')?'restore':'delete';
    if(action==='delete'&&!confirm('Остаточно видалити '+ids.length+' файлів із карантину? Цю дію неможливо скасувати.'))return;
    button.prop('disabled',true);
    cleanupRequest(action,{ids}).done(r=>{
      report(box,r.data?.message||'Операцію завершено.',!r.success);
      if(r.success)loadQuarantine(box);
    }).fail(()=>report(box,'Помилка запиту.',true)).always(()=>button.prop('disabled',false));
  });
  $('#uamm-cleanup-refresh-quarantine').on('click',()=>loadQuarantine('#uamm-cleanup-quarantine-result'));
  if($('#uamm-cleanup-quarantine-result').length)loadQuarantine('#uamm-cleanup-quarantine-result');
  if($('#uamm-cleanup-quarantine-page').length)loadQuarantine('#uamm-cleanup-quarantine-page');
});
