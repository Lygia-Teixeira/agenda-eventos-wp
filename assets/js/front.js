document.addEventListener('DOMContentLoaded', function () {
  const floating = document.getElementById('aleFloating');

  if (floating) {
    const tab = floating.querySelector('.ale-tab');
    const panel = floating.querySelector('.ale-panel');
    const close = floating.querySelector('.ale-close');

    if (tab && panel) {
      tab.addEventListener('click', () => {
        floating.classList.add('is-open');
        tab.setAttribute('aria-expanded', 'true');
        panel.setAttribute('aria-hidden', 'false');
      });
    }

    if (close && panel && tab) {
      close.addEventListener('click', () => {
        floating.classList.remove('is-open');
        tab.setAttribute('aria-expanded', 'false');
        panel.setAttribute('aria-hidden', 'true');
      });
    }

    const slides = Array.from(floating.querySelectorAll('.ale-slide'));
    const prev = floating.querySelector('.ale-slider-prev');
    const next = floating.querySelector('.ale-slider-next');
    const dots = Array.from(floating.querySelectorAll('.ale-slider-dot'));
    const counter = floating.querySelector('.ale-current-slide');

    let current = 0;
    let touchStartX = 0;

    function showSlide(index) {
      if (!slides.length) return;
      if (index < 0) index = slides.length - 1;
      if (index >= slides.length) index = 0;
      current = index;

      slides.forEach((slide, i) => slide.classList.toggle('is-active', i === current));
      dots.forEach((dot, i) => dot.classList.toggle('is-active', i === current));
      if (counter) counter.textContent = String(current + 1);
    }

    if (prev) prev.addEventListener('click', () => showSlide(current - 1));
    if (next) next.addEventListener('click', () => showSlide(current + 1));

    dots.forEach(dot => {
      dot.addEventListener('click', () => showSlide(parseInt(dot.dataset.slide || '0', 10)));
    });

    const slider = floating.querySelector('.ale-slider');
    if (slider && slides.length > 1) {
      slider.addEventListener('touchstart', e => {
        touchStartX = e.changedTouches[0].screenX;
      }, { passive: true });

      slider.addEventListener('touchend', e => {
        const diff = e.changedTouches[0].screenX - touchStartX;
        if (Math.abs(diff) >= 45) {
          showSlide(diff < 0 ? current + 1 : current - 1);
        }
      }, { passive: true });
    }
  }

  // Modal de detalhes
  function getModal() {
    return document.getElementById('aleEventModal') || document.getElementById('aleAgendaModal');
  }

  function openModal(templateId) {
    const modal = getModal();
    const template = document.getElementById(templateId);
    if (!modal || !template) return;

    const content = modal.querySelector('.ale-modal-content');
    content.innerHTML = '';
    content.appendChild(template.content.cloneNode(true));

    modal.classList.add('is-open');
    modal.setAttribute('aria-hidden', 'false');
    document.documentElement.classList.add('ale-modal-open');
    document.body.classList.add('ale-modal-open');
  }

  function closeModal() {
    const modals = document.querySelectorAll('.ale-modal.is-open');
    modals.forEach(modal => {
      modal.classList.remove('is-open');
      modal.setAttribute('aria-hidden', 'true');
      const content = modal.querySelector('.ale-modal-content');
      if (content) content.innerHTML = '';
    });

    document.documentElement.classList.remove('ale-modal-open');
    document.body.classList.remove('ale-modal-open');
  }

  document.addEventListener('click', function(e) {
    const opener = e.target.closest('.ale-open-modal');
    if (opener) {
      e.preventDefault();
      openModal(opener.dataset.template);
      return;
    }

    if (e.target.closest('[data-ale-close-modal]')) {
      e.preventDefault();
      closeModal();
    }
  });

  document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') closeModal();
  });

  // Filtros + paginação da agenda
  const text = document.querySelector('.ale-filter-text');
  const category = document.querySelector('.ale-filter-category');
  const start = document.querySelector('.ale-filter-start');
  const end = document.querySelector('.ale-filter-end');
  const clearButton = document.querySelector('.ale-filter-clear');
  const countLabel = document.querySelector('.ale-filter-count');
  const items = Array.from(document.querySelectorAll('.ale-list-item'));

  function updateFilterFieldState(el) {
    if (!el) return;

    const hasValue = String(el.value || '').trim() !== '';
    el.classList.toggle('ale-field-has-value', hasValue);
  }

  [text, category, start, end].forEach(el => {
    if (!el) return;

    updateFilterFieldState(el);

    el.addEventListener('input', function () {
      updateFilterFieldState(el);
    });

    el.addEventListener('change', function () {
      updateFilterFieldState(el);
    });
  });

  const noResults = document.querySelector('.ale-no-results');
  const pagination = document.querySelector('.ale-pagination');

  const perPage = 10;
  let currentPage = 1;
  let filteredItems = [];

  function normalizeText(value) {
    return String(value || '')
      .normalize('NFD')
      .replace(/[\u0300-\u036f]/g, '')
      .toLowerCase()
      .trim();
  }

  function validDate(value) {
    return /^\d{4}-\d{2}-\d{2}$/.test(value || '');
  }

  function updateCount(total) {
    if (!countLabel) return;
    countLabel.textContent = total === 1 ? '1 evento encontrado' : total + ' eventos encontrados';
  }

  function buildPagination(totalPages) {
    if (!pagination) return;

    pagination.innerHTML = '';

    if (totalPages <= 1) {
      pagination.hidden = true;
      return;
    }

    pagination.hidden = false;

    const prev = document.createElement('button');
    prev.type = 'button';
    prev.className = 'ale-page-button ale-page-prev';
    prev.textContent = '‹ Anterior';
    prev.disabled = currentPage === 1;
    prev.addEventListener('click', () => {
      if (currentPage > 1) {
        currentPage--;
        renderPage();
      }
    });
    pagination.appendChild(prev);

    const pagesWrap = document.createElement('div');
    pagesWrap.className = 'ale-page-numbers';

    for (let page = 1; page <= totalPages; page++) {
      const btn = document.createElement('button');
      btn.type = 'button';
      btn.className = 'ale-page-button ale-page-number';
      btn.textContent = String(page);

      if (page === currentPage) {
        btn.classList.add('is-active');
        btn.setAttribute('aria-current', 'page');
      }

      btn.addEventListener('click', () => {
        currentPage = page;
        renderPage();
      });

      pagesWrap.appendChild(btn);
    }

    pagination.appendChild(pagesWrap);

    const next = document.createElement('button');
    next.type = 'button';
    next.className = 'ale-page-button ale-page-next';
    next.textContent = 'Próxima ›';
    next.disabled = currentPage === totalPages;
    next.addEventListener('click', () => {
      if (currentPage < totalPages) {
        currentPage++;
        renderPage();
      }
    });
    pagination.appendChild(next);
  }

  function renderPage() {
    // Garante que o tema não force a exibição dos cards filtrados.
    items.forEach(item => {
      item.hidden = true;
      item.style.setProperty('display', 'none', 'important');
    });

    const total = filteredItems.length;
    updateCount(total);
    const totalPages = Math.max(1, Math.ceil(total / perPage));

    if (currentPage > totalPages) {
      currentPage = totalPages;
    }

    const first = (currentPage - 1) * perPage;
    const last = first + perPage;

    filteredItems.slice(first, last).forEach(item => {
      item.hidden = false;
      item.style.removeProperty('display');
    });

    if (noResults) {
      noResults.hidden = total > 0;
      if (total === 0) {
        noResults.style.removeProperty('display');
      } else {
        noResults.style.setProperty('display', 'none', 'important');
      }
    }
    buildPagination(total > 0 ? totalPages : 0);
  }

  function filterEvents() {
    const q = normalizeText(text?.value);
    const cat = normalizeText(category?.value);
    const filterStart = validDate(start?.value) ? start.value : '';
    const filterEnd = validDate(end?.value) ? end.value : '';

    filteredItems = items.filter(item => {
      const searchable = normalizeText(item.dataset.search);
      const itemCategory = normalizeText(item.dataset.category);
      const itemStart = validDate(item.dataset.start) ? item.dataset.start : '';
      const itemEnd = validDate(item.dataset.end) ? item.dataset.end : itemStart;

      const matchesKeyword = !q || searchable.includes(q);
      const matchesCategory = !cat || itemCategory === cat;

      // O período do evento precisa cruzar o período pesquisado.
      const matchesInitialDate =
        !filterStart || !itemEnd || itemEnd >= filterStart;

      const matchesFinalDate =
        !filterEnd || !itemStart || itemStart <= filterEnd;

      return (
        matchesKeyword &&
        matchesCategory &&
        matchesInitialDate &&
        matchesFinalDate
      );
    });

    currentPage = 1;
    renderPage();
  }

  [text, category, start, end].forEach(el => {
    if (!el) return;
    el.addEventListener('input', filterEvents);
    el.addEventListener('change', filterEvents);
  });

  if (clearButton) {
    clearButton.addEventListener('click', function () {
      if (text) text.value = '';
      if (category) category.value = '';
      if (start) start.value = '';
      if (end) end.value = '';

      [text, category, start, end].forEach(updateFilterFieldState);
      filterEvents();
      if (text) text.focus();
    });
  }

  filterEvents();

  // Expansão da foto do evento
  const imageLightbox = document.getElementById('aleImageLightbox');

  function openImageLightbox(src, alt) {
    if (!imageLightbox || !src) return;

    const image = imageLightbox.querySelector('.ale-image-lightbox-img');
    if (!image) return;

    image.src = src;
    image.alt = alt || 'Imagem do evento';

    imageLightbox.classList.add('is-open');
    imageLightbox.setAttribute('aria-hidden', 'false');
    document.documentElement.classList.add('ale-modal-open');
    document.body.classList.add('ale-modal-open');
  }

  function closeImageLightbox() {
    if (!imageLightbox) return;

    const image = imageLightbox.querySelector('.ale-image-lightbox-img');
    imageLightbox.classList.remove('is-open');
    imageLightbox.setAttribute('aria-hidden', 'true');

    if (image) {
      image.src = '';
      image.alt = '';
    }

    if (!document.querySelector('.ale-modal.is-open')) {
      document.documentElement.classList.remove('ale-modal-open');
      document.body.classList.remove('ale-modal-open');
    }
  }

  document.addEventListener('click', function(e) {
    const imageButton = e.target.closest('.ale-image-expand');

    if (imageButton) {
      e.preventDefault();
      openImageLightbox(imageButton.dataset.image, imageButton.dataset.alt);
      return;
    }

    if (e.target.closest('[data-ale-close-image]')) {
      e.preventDefault();
      closeImageLightbox();
    }
  });

  document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape' && imageLightbox?.classList.contains('is-open')) {
      closeImageLightbox();
    }
  });

});
