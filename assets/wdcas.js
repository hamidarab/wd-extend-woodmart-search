jQuery(function ($) {
  const debounce = (fn, ms) => {
    let t;
    return function (...args) {
      const ctx = this;
      clearTimeout(t);
      t = setTimeout(() => fn.apply(ctx, args), ms);
    };
  };

  const sel = {
      form: 'form.wdcas-form',
      input: '.wdcas-form .wdcas-input',
      resultsWrap: '.wd-search-results',
      resultsContent: '.wd-search-results .wd-scroll-content',
      list: '.wd-results-list',
      item: '.wd-suggest-item',
      link: '.wd-suggest-link'
    };

  function getWrap($form){ return $form.closest('.wd-search-form'); }
  function getBox($form){ return getWrap($form).find(sel.resultsContent); }
  function openWrap($form){ getWrap($form).addClass('wdcas-open'); $('body').addClass('wd-search-opened'); }
  function closeAll(){ $('.wd-search-form').removeClass('wdcas-open'); $('body').removeClass('wd-search-opened'); }

  function ensureResultsBox($form){
    let $box = getBox($form);
    if (!$box.length) {
      getWrap($form).find('.wd-search-results-wrapper').html(
        '<div class="wd-search-results wd-dropdown-results wd-dropdown wd-scroll"><div class="wd-scroll-content"></div></div>'
      );
      $box = getBox($form);
    }
    return $box;
  }

  function setActive($form, idx){
    const $list = getBox($form).find(sel.list);
    const $items = $list.find(sel.item);
    $items.removeClass('is-active');
    if (!$items.length) return;
    const max = $items.length - 1;
    let i = Math.max(0, Math.min(idx, max));
    $items.eq(i).addClass('is-active');
    const el = $items.get(i);
    const parent = $list.get(0);
    if (el && parent) {
      const eb = el.getBoundingClientRect(), pb = parent.getBoundingClientRect();
      if (eb.top < pb.top) parent.scrollTop -= (pb.top - eb.top);
      else if (eb.bottom > pb.bottom) parent.scrollTop += (eb.bottom - pb.bottom);
    }
    $form.data('active-index', i);
  }

  function doSearch($form, q) {
    const minSymbols = parseInt($form.data('symbols_count'), 10) || 3;
    const count      = parseInt($form.data('count'), 10) || 10;
    const postType   = $form.data('post_type') || 'product';
    const price      = parseInt($form.data('price'), 10) === 1;
    const thumb      = parseInt($form.data('thumbnail'), 10) === 1;
    const englishMeta = getWrap($form).find('.wdcas-english-meta').val() || 'english_name';
    const $wrap = getWrap($form);

    let $box = ensureResultsBox($form);

    if (q.length < minSymbols) { $box.html(''); $wrap.removeClass('wdcas-open'); return; }

    $.ajax({
      url: WDCAS.ajax_url,
      type: 'POST',
      dataType: 'json',
      data: {
        action: WDCAS.action,
        nonce: WDCAS.nonce,
        q,
        limit: count,
        post_type: postType,
        price: price ? 1 : 0,
        thumbnail: thumb ? 1 : 0,
        english_meta: englishMeta
      },
      beforeSend(){ $wrap.addClass('wdcas-loading'); },
      complete(){ $wrap.removeClass('wdcas-loading'); },
      success(resp){
        $box = ensureResultsBox($form);
        if (resp && resp.success) {
          $box.html(resp.data.html);
        } else {
          $box.html('<div class="wd-empty">'+WDCAS.i18n.nores+'</div>');
        }
        openWrap($form);
        setActive($form, 0);
      },
      error(){
        $box = ensureResultsBox($form);
        $box.html('<div class="wd-empty">'+WDCAS.i18n.error+'</div>');
        openWrap($form);
      }
    });
  }

  $(document).on('input', sel.input, debounce(function(){
    const $form = $(this).closest(sel.form);
    if (!$form.length) return;
    const raw = $(this).val();
    const query = typeof raw === 'string' ? raw.trim() : '';
    doSearch($form, query);
  }, 220));

  $(document).on('click', function(e){ if (!$(e.target).closest('.wd-search-form').length) closeAll(); });

  $(document).on('mouseenter', sel.item, function(){
    const $form = $(this).closest('.wd-search-form').find(sel.form);
    $(this).addClass('is-active').siblings().removeClass('is-active');
    $form.data('active-index', $(this).index());
  });

  $(document).on('click', sel.item + ' ' + sel.link, function(e){
    // default navigation
  });

  $(document).on('keydown', sel.input, function(e){
    const $form = $(this).closest(sel.form);
    const $list = getBox($form).find(sel.list);
    const $items = $list.find(sel.item);
    if (!$items.length) return;

    let idx = $form.data('active-index') || 0;

    if (e.key === 'ArrowDown') { e.preventDefault(); idx = Math.min(idx + 1, $items.length - 1); setActive($form, idx); }
    else if (e.key === 'ArrowUp') { e.preventDefault(); idx = Math.max(idx - 1, 0); setActive($form, idx); }
    else if (e.key === 'Enter') {
      const $a = $items.eq(idx).find(sel.link).first();
      if ($a.length) { window.location.href = $a.attr('href'); }
    } else if (e.key === 'Escape') {
      closeAll();
    }
  });
});
