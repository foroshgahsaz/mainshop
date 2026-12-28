document.addEventListener('DOMContentLoaded', () => {
  initHeaderMetrics();
  initMobileBottomNavMetrics();
  initMegaMenu();
  initMegaMenuLazyLoad();
  initMegaFamilyTabs();
  initMobileMegaSplit();
  initCartBadgeSync();
  initBrandsNavDropdowns();
  initMainSwiper();
  initHomeHeroSwiper();
  initHomePlansSwiper();
  initHomePartnersSwiper();
  initProductSwipers();
  initBlogSwiper();
  initProgTabs();
  initCartEvents();
  initLoginTriggers();
  initHeaderUserMenu();
  initShopAdminBarOffset();
  initSearchModalEvents();
  initHeaderSearchSuggest();
});

function requestCloseLoginModal() {
  if (typeof Livewire !== 'undefined') {
    Livewire.dispatch('request-close-login-modal');

    return;
  }

  toggleElement('loginModal', false);
}

function openLoginModal(redirectUrl) {
  const redirect = redirectUrl || window.location.href;

  toggleElement('loginModal', true);

  const dispatchOpen = () => {
    if (typeof Livewire === 'undefined') {
      return false;
    }

    Livewire.dispatch('open-login-modal', { redirect });

    return true;
  };

  if (!dispatchOpen()) {
    document.addEventListener('livewire:init', () => dispatchOpen(), { once: true });
    return;
  }
}

function initLoginTriggers() {
  document.addEventListener('click', (event) => {
    const trigger = event.target.closest('[data-open-login]');

    if (!trigger) {
      return;
    }

    event.preventDefault();
    openLoginModal(trigger.dataset.loginRedirect || window.location.href);
  });
}

function initHeaderMetrics() {
  const header = document.querySelector('.shop-header');
  if (!header) return;

  const sync = () => {
    document.documentElement.style.setProperty('--shop-header-height', `${header.offsetHeight}px`);
  };

  sync();

  if (typeof ResizeObserver !== 'undefined') {
    const observer = new ResizeObserver(sync);
    observer.observe(header);
  }

  window.addEventListener('resize', sync);
}

function initMobileBottomNavMetrics() {
  const nav = document.querySelector('.mobile-bottom-nav');
  if (!nav) return;

  const sync = () => {
    const height = nav.offsetHeight;
    document.documentElement.style.setProperty('--mobile-bottom-nav-height', `${height}px`);
  };

  sync();

  if (typeof ResizeObserver !== 'undefined') {
    const observer = new ResizeObserver(sync);
    observer.observe(nav);
  }

  window.addEventListener('resize', sync);
}

function initSearchModalEvents() {
  const modal = document.getElementById('searchModal');
  if (!modal) return;

  modal.addEventListener('click', (event) => {
    if (event.target === modal) {
      toggleSearchModal(false);
    }
  });

  document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape' && modal.classList.contains('is-open')) {
      toggleSearchModal(false);
    }
  });

  setupLiveSearchSuggest({
    input: modal.querySelector('#searchModalInput'),
    liveBox: modal.querySelector('#searchModalLiveResults'),
    defaultBox: modal.querySelector('#searchModalDefaultContent'),
    suggestUrl: modal.dataset.suggestUrl,
    minChars: parseInt(modal.dataset.minChars || '3', 10),
    onNavigate: () => toggleSearchModal(false),
  });
}

function initHeaderSearchSuggest() {
  const root = document.getElementById('headerSearchSuggest');
  if (!root) {
    return;
  }

  const liveBox = root.querySelector('#headerSearchDropdown');
  const input = root.querySelector('#headerSearchInput');

  setupLiveSearchSuggest({
    input,
    liveBox,
    suggestUrl: root.dataset.suggestUrl,
    minChars: parseInt(root.dataset.minChars || '3', 10),
    onNavigate: () => liveBox?.classList.add('hidden'),
  });

  document.addEventListener('click', (event) => {
    if (!root.contains(event.target)) {
      liveBox?.classList.add('hidden');
    }
  });

  input?.addEventListener('focus', () => {
    if (liveBox?.innerHTML.trim() !== '' && input.value.trim().length >= parseInt(root.dataset.minChars || '3', 10)) {
      liveBox.classList.remove('hidden');
    }
  });
}

function setupLiveSearchSuggest({ input, liveBox, defaultBox = null, suggestUrl, minChars = 3, onNavigate = null }) {
  if (!input || !liveBox || !suggestUrl) {
    return;
  }

  let debounceTimer = null;
  let abortController = null;

  const hideLive = () => {
    liveBox.classList.add('hidden');
  };

  const showLive = () => {
    liveBox.classList.remove('hidden');
  };

  const resetView = () => {
    hideLive();
    liveBox.innerHTML = '';
    defaultBox?.classList.remove('hidden');
  };

  if (onNavigate) {
    liveBox.addEventListener('click', (event) => {
      if (event.target.closest('a')) {
        onNavigate();
      }
    });
  }

  const renderResults = (payload) => {
    const items = payload.items || [];
    const total = payload.total || 0;
    const query = payload.query || '';
    const allUrl = payload.all_results_url || `/products?search=${encodeURIComponent(query)}`;
    const showAllLink = total > items.length;

    if (items.length === 0) {
      liveBox.innerHTML = `
        <p class="search-modal__live-empty">نتیجه‌ای برای «${escapeHtml(query)}» پیدا نشد.</p>
        <a href="${escapeHtml(allUrl)}" class="search-modal__live-all">جستجو در همه محصولات</a>
      `;
      showLive();
      defaultBox?.classList.add('hidden');
      return;
    }

    const rows = items.map((item) => `
      <a href="${escapeHtml(item.url)}" class="search-modal__live-item" role="option">
        <img src="${escapeHtml(item.image)}" alt="" class="search-modal__live-thumb" loading="lazy">
        <span class="search-modal__live-name">${escapeHtml(item.name)}</span>
        <span class="search-modal__live-price">${escapeHtml(item.price)}</span>
      </a>
    `).join('');

    const allLink = showAllLink
      ? `<a href="${escapeHtml(allUrl)}" class="search-modal__live-all">مشاهده همه</a>`
      : '';

    liveBox.innerHTML = `
      <p class="search-modal__live-heading">${items.length} از ${total} نتیجه</p>
      <div class="search-modal__live-list">${rows}</div>
      ${allLink}
    `;
    showLive();
    defaultBox?.classList.add('hidden');
  };

  const fetchSuggestions = (query) => {
    if (abortController) {
      abortController.abort();
    }

    abortController = new AbortController();

    fetch(`${suggestUrl}?q=${encodeURIComponent(query)}`, {
      headers: { Accept: 'application/json' },
      signal: abortController.signal,
    })
      .then((response) => (response.ok ? response.json() : null))
      .then((data) => {
        if (!data || data.query !== query) {
          return;
        }
        renderResults(data);
      })
      .catch(() => {});
  };

  input.addEventListener('input', () => {
    const value = input.value.trim();

    clearTimeout(debounceTimer);

    if (value.length < minChars) {
      resetView();
      return;
    }

    debounceTimer = setTimeout(() => fetchSuggestions(value), 280);
  });
}

function escapeHtml(value) {
  return String(value)
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;');
}

function toggleSearchModal(show) {
  const modal = document.getElementById('searchModal');
  if (!modal) return;

  const input = modal.querySelector('.search-modal__input');

  if (show) {
    modal.classList.add('is-open');
    modal.setAttribute('aria-hidden', 'false');
    document.body.style.overflow = 'hidden';
    setTimeout(() => input?.focus(), 200);
  } else {
    modal.classList.remove('is-open');
    modal.setAttribute('aria-hidden', 'true');
    document.body.style.overflow = '';
    if (input) {
      input.value = '';
      input.dispatchEvent(new Event('input', { bubbles: true }));
    }
  }
}

window.toggleSearchModal = toggleSearchModal;

function initHeaderUserMenu() {
  const closeAll = () => {
    document.querySelectorAll('.header-user-dropdown.open').forEach((dropdown) => {
      dropdown.classList.remove('open');
      dropdown.querySelector('.header-user-dropdown-toggle')?.setAttribute('aria-expanded', 'false');
    });
  };

  document.addEventListener('click', (event) => {
    const toggle = event.target.closest('.header-user-dropdown-toggle');
    if (toggle) {
      event.stopPropagation();
      const dropdown = toggle.closest('.header-user-dropdown');
      if (!dropdown) return;

      const willOpen = !dropdown.classList.contains('open');
      closeAll();
      if (willOpen) {
        dropdown.classList.add('open');
        toggle.setAttribute('aria-expanded', 'true');
      }
      return;
    }

    if (!event.target.closest('.header-user-dropdown')) {
      closeAll();
    }
  });

  document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape') closeAll();
  });
}

function initShopAdminBarOffset() {
  const bar = document.getElementById('storeAdminBar');
  if (!bar) return;

  const header = document.querySelector('.shop-header');

  const sync = () => {
    const barHeight = bar.offsetHeight;
    document.documentElement.style.setProperty('--shop-admin-bar-height', `${barHeight}px`);

    if (header) {
      document.documentElement.style.setProperty('--shop-header-height', `${header.offsetHeight}px`);
    }
  };

  sync();

  if (typeof ResizeObserver !== 'undefined') {
    const observer = new ResizeObserver(sync);
    observer.observe(bar);
    if (header) observer.observe(header);
  }

  window.addEventListener('resize', sync);
}

function initCartEvents() {
  document.addEventListener('click', (event) => {
    if (event.target.closest('[data-open-cart]')) {
      event.preventDefault();
      toggleCartSidebar(true);
      return;
    }

    if (event.target.closest('[data-close-cart]')) {
      toggleCartSidebar(false);
      const closer = event.target.closest('[data-close-cart]');
      if (closer?.tagName !== 'A') {
        event.preventDefault();
      }
    }
  });

  const registerLivewireCartEvents = () => {
    if (typeof Livewire === 'undefined') return;
    Livewire.on('open-cart-sidebar', () => toggleCartSidebar(true));
  };

  document.addEventListener('livewire:init', registerLivewireCartEvents);
  registerLivewireCartEvents();

  const sidebar = document.getElementById('cartSidebar');
  sidebar?.querySelector('[data-cart-backdrop]')?.addEventListener('click', () => toggleCartSidebar(false));
}

function toggleCartSidebar(show) {
  const sidebar = document.getElementById('cartSidebar');
  const content = document.getElementById('cartContent');
  const backdrop = sidebar?.querySelector('[data-cart-backdrop]');
  if (!sidebar || !content || !backdrop) return;

  if (show) {
    window.Livewire?.dispatch('load-cart-sidebar');
    sidebar.classList.remove('invisible');
    sidebar.classList.add('is-open');
    document.body.classList.add('cart-sidebar-open');
    requestAnimationFrame(() => {
      content.classList.add('open');
    });
  } else {
    content.classList.remove('open');
    sidebar.classList.remove('is-open');
    document.body.classList.remove('cart-sidebar-open');
    setTimeout(() => sidebar.classList.add('invisible'), 300);
  }
}

window.toggleCartSidebar = toggleCartSidebar;

function initHomeHeroSwiper() {
  const root = document.querySelector('.homeHeroSwiper');
  if (!root || typeof Swiper === 'undefined') return null;

  return new Swiper(root, {
    slidesPerView: 1,
    spaceBetween: 0,
    loop: true,
    grabCursor: true,
    pagination: {
      el: root.querySelector('.swiper-pagination'),
      clickable: true,
    },
  });
}

const HOME_HUB_MOBILE_MQ = '(max-width: 760px)';

function initResponsiveHomeSwiper(root, options) {
  if (!root || typeof Swiper === 'undefined') {
    return null;
  }

  const mq = window.matchMedia(HOME_HUB_MOBILE_MQ);
  let instance = null;

  const sync = () => {
    if (mq.matches && !instance) {
      instance = new Swiper(root, options);
    } else if (!mq.matches && instance) {
      instance.destroy(true, true);
      instance = null;
    }
  };

  sync();
  mq.addEventListener('change', sync);

  return { getInstance: () => instance };
}

function initHomePlansSwiper() {
  const root = document.querySelector('.homePlansSwiper');
  if (!root) {
    return null;
  }

  return initResponsiveHomeSwiper(root, {
    slidesPerView: 2,
    spaceBetween: 10,
    grabCursor: true,
    watchOverflow: true,
    pagination: {
      el: root.querySelector('.swiper-pagination'),
      clickable: true,
    },
  });
}

function initHomePartnersSwiper() {
  const root = document.querySelector('.homePartnersSwiper');
  if (!root) {
    return null;
  }

  return initResponsiveHomeSwiper(root, {
    slidesPerView: 2,
    spaceBetween: 12,
    grabCursor: true,
    watchOverflow: true,
    pagination: {
      el: root.querySelector('.swiper-pagination'),
      clickable: true,
    },
  });
}

function initMainSwiper() {
  const root = document.querySelector('.mainSwiper');
  if (!root || typeof Swiper === 'undefined') return null;

  const swiper = new Swiper(root, {
    slidesPerView: 'auto',
    centeredSlides: true,
    spaceBetween: 10,
    grabCursor: true,
    loop: true,
    loopAdditionalSlides: 3,
    loopedSlides: 3,
    watchSlidesProgress: true,
    pagination: {
      el: root.querySelector('.swiper-pagination'),
      clickable: true,
    },
    breakpoints: {
      768: { spaceBetween: 18 },
      1200: { spaceBetween: 20 },
    },
    on: {
      init(instance) {
        requestAnimationFrame(() => {
          instance.slideToLoop(0, 0, false);
          instance.update();
        });
      },
    },
  });

  return swiper;
}

function createAutoHorizontalSwiper(el, { spaceBetween = 16, withNav = true, navRoot = null } = {}) {
  if (!el || typeof Swiper === 'undefined') {
    return null;
  }

  const section = el.closest('section');
  const navScope = navRoot || section;
  const config = {
    slidesPerView: 'auto',
    spaceBetween,
    grabCursor: true,
    threshold: 12,
    touchAngle: 30,
    touchReleaseOnEdges: true,
    slideToClickedSlide: false,
    preventClicks: true,
    preventClicksPropagation: true,
    resistanceRatio: 0.85,
    freeMode: {
      enabled: true,
      momentum: true,
      momentumRatio: 0.9,
      momentumVelocityRatio: 0.9,
      sticky: false,
    },
  };

  if (withNav) {
    config.navigation = {
      nextEl: navScope?.querySelector('[data-swiper-next]'),
      prevEl: navScope?.querySelector('[data-swiper-prev]'),
    };
  }

  return new Swiper(el, config);
}

function initCategorySwiper(el) {
  if (!el || typeof Swiper === 'undefined') {
    return null;
  }

  return new Swiper(el, {
    slidesPerView: 3.15,
    spaceBetween: 10,
    grabCursor: true,
    watchOverflow: true,
    resistanceRatio: 0.85,
    breakpoints: {
      768: { slidesPerView: 'auto', spaceBetween: 25 },
    },
  });
}

function initListingCategorySwiper(el) {
  if (!el || el.classList.contains('swiper-initialized')) {
    return null;
  }

  if (typeof Swiper === 'undefined') {
    return null;
  }

  const isRtl = document.documentElement.getAttribute('dir') === 'rtl';

  return new Swiper(el, {
    slidesPerView: 'auto',
    spaceBetween: 16,
    grabCursor: true,
    watchOverflow: true,
    rtl: isRtl,
    freeMode: {
      enabled: true,
      momentum: true,
    },
    resistanceRatio: 0.85,
  });
}

function initFeaturedDealsSwiper(el) {
  const section = el.closest('.special-sale-section') || el.closest('.featured-deals-section');

  return new Swiper(el, {
    slidesPerView: 2.25,
    spaceBetween: 12,
    grabCursor: true,
    watchOverflow: true,
    navigation: {
      nextEl: section?.querySelector('[data-swiper-next]'),
      prevEl: section?.querySelector('[data-swiper-prev]'),
    },
    breakpoints: {
      768: { slidesPerView: 3.4, spaceBetween: 16 },
      1024: { slidesPerView: 4.4, spaceBetween: 18 },
      1280: { slidesPerView: 5.3, spaceBetween: 20 },
    },
  });
}

function initProductSwipers() {
  document.querySelectorAll('.categorySwiper').forEach((el) => {
    if (el.closest('.listing-category-carousel')) {
      initListingCategorySwiper(el);
    } else {
      initCategorySwiper(el);
    }
  });

  document.querySelectorAll('.featuredDealsSwiper').forEach((el) => {
    initFeaturedDealsSwiper(el);
  });

  document.querySelectorAll('.programmingSwiper').forEach((el) => {
    createAutoHorizontalSwiper(el);
  });

  document.querySelectorAll('.productSwiper').forEach((el) => {
    createAutoHorizontalSwiper(el, { spaceBetween: 12 });
  });
}

function initBlogSwiper() {
  const root = document.querySelector('.blogSwiper');
  if (!root || typeof Swiper === 'undefined') {
    return;
  }

  new Swiper(root, {
    slidesPerView: 1.1,
    spaceBetween: 14,
    grabCursor: true,
    navigation: {
      nextEl: '.blog-nav-next',
      prevEl: '.blog-nav-prev',
    },
    breakpoints: {
      640: { slidesPerView: 2, spaceBetween: 16 },
      1024: { slidesPerView: 3, spaceBetween: 18 },
      1280: { slidesPerView: 4, spaceBetween: 20 },
    },
  });
}

function initBrandsNavDropdowns() {
  document.querySelectorAll('[data-brands-nav]').forEach((wrap) => {
    if (wrap.dataset.brandsBound === '1') {
      return;
    }

    wrap.dataset.brandsBound = '1';

    const panel = wrap.querySelector('.shop-nav-brands__panel');
    const trigger = wrap.querySelector('button');
    if (!panel || !trigger) {
      return;
    }

    let timer = null;

    const open = () => {
      if (timer) {
        clearTimeout(timer);
        timer = null;
      }

      wrap.classList.add('is-open');
      panel.classList.remove('hidden');
      panel.setAttribute('aria-hidden', 'false');
      trigger.setAttribute('aria-expanded', 'true');
    };

    const close = () => {
      timer = setTimeout(() => {
        wrap.classList.remove('is-open');
        panel.classList.add('hidden');
        panel.setAttribute('aria-hidden', 'true');
        trigger.setAttribute('aria-expanded', 'false');
      }, 140);
    };

    wrap.addEventListener('mouseenter', open);
    wrap.addEventListener('mouseleave', close);
    wrap.addEventListener('focusin', open);
    wrap.addEventListener('focusout', (event) => {
      if (!wrap.contains(event.relatedTarget)) {
        close();
      }
    });
  });
}

function initMegaMenu() {
  const container = document.getElementById('megaMenuContainer');
  const megaBox = document.getElementById('megaMenuBox');
  const megaBackdrop = document.getElementById('megaMenuBackdrop');
  if (!container || !megaBox || container.dataset.megaBound === '1') {
    return;
  }

  container.dataset.megaBound = '1';

  let timer = null;
  const open = () => {
    if (timer) { clearTimeout(timer); timer = null; }
    loadMegaMenuPanels();
    megaBox.classList.add('is-open');
    megaBox.setAttribute('aria-hidden', 'false');
    document.body.classList.add('mega-menu-open');
  };
  const close = () => {
    timer = setTimeout(() => {
      megaBox.classList.remove('is-open');
      megaBox.setAttribute('aria-hidden', 'true');
      document.body.classList.remove('mega-menu-open');
    }, 180);
  };

  container.addEventListener('mouseenter', open);
  container.addEventListener('mouseleave', close);
  megaBox.addEventListener('mouseenter', open);
  megaBox.addEventListener('mouseleave', close);
  megaBackdrop?.addEventListener('click', close);
}

function initMegaFamilyTabs() {
  const root = document.querySelector('[data-mega-families]');
  if (!root || root.dataset.megaFamiliesBound === '1') {
    return;
  }
  root.dataset.megaFamiliesBound = '1';

  const tabs = root.querySelectorAll('[data-mega-family-tab]');
  const panels = root.querySelectorAll('[data-mega-family-panel]');
  if (!tabs.length || !panels.length) {
    return;
  }

  const activate = (familyId) => {
    tabs.forEach((tab) => {
      const active = tab.dataset.megaFamilyTab === String(familyId);
      tab.classList.toggle('is-active', active);
      tab.setAttribute('aria-selected', active ? 'true' : 'false');
    });
    panels.forEach((panel) => {
      const active = panel.dataset.megaFamilyPanel === String(familyId);
      panel.classList.toggle('is-active', active);
      panel.toggleAttribute('hidden', !active);
    });
  };

  tabs.forEach((tab) => {
    tab.addEventListener('mouseenter', () => activate(tab.dataset.megaFamilyTab));
    tab.addEventListener('focus', () => activate(tab.dataset.megaFamilyTab));
    tab.addEventListener('click', () => activate(tab.dataset.megaFamilyTab));
  });
}

function initMobileMegaSplit() {
  const root = document.querySelector('[data-mobile-mega-split]');
  if (!root || root.dataset.mobileMegaSplitBound === '1') {
    return;
  }
  root.dataset.mobileMegaSplitBound = '1';

  const tabs = root.querySelectorAll('[data-mobile-mega-family-tab]');
  const panels = root.querySelectorAll('[data-mobile-mega-family-panel]');

  const activateFamily = (familyId) => {
    tabs.forEach((tab) => {
      const active = tab.dataset.mobileMegaFamilyTab === String(familyId);
      tab.classList.toggle('is-active', active);
      tab.setAttribute('aria-selected', active ? 'true' : 'false');
    });
    panels.forEach((panel) => {
      const active = panel.dataset.mobileMegaFamilyPanel === String(familyId);
      panel.classList.toggle('is-active', active);
      panel.toggleAttribute('hidden', !active);
    });
  };

  tabs.forEach((tab) => {
    tab.addEventListener('click', () => activateFamily(tab.dataset.mobileMegaFamilyTab));
  });

  root.querySelectorAll('[data-mobile-mega-section-toggle]').forEach((btn) => {
    btn.addEventListener('click', () => {
      const section = btn.closest('.shop-mobile-mega-split__section');
      if (!section) {
        return;
      }
      const panel = section.closest('[data-mobile-mega-family-panel]');
      panel?.querySelectorAll('.shop-mobile-mega-split__section').forEach((other) => {
        if (other !== section) {
          other.classList.remove('is-expanded');
          other.querySelector('[data-mobile-mega-section-toggle]')?.setAttribute('aria-expanded', 'false');
        }
      });
      const expanded = section.classList.toggle('is-expanded');
      btn.setAttribute('aria-expanded', expanded ? 'true' : 'false');
    });
  });

  if (tabs.length) {
    activateFamily(tabs[0].dataset.mobileMegaFamilyTab);
  }
}

let megaMenuLoadPromise = null;

function initMegaMenuLazyLoad() {
  const trigger = document.querySelector('[onclick*="mobileMegaMenu"]');
  trigger?.addEventListener('click', () => {
    loadMegaMenuPanels();
  });
}

function loadMegaMenuPanels() {
  if (megaMenuLoadPromise) {
    return megaMenuLoadPromise;
  }

  const megaBox = document.getElementById('megaMenuBox');
  const url = megaBox?.dataset.megaMenuUrl;
  if (!url) {
    return Promise.resolve();
  }

  megaMenuLoadPromise = fetch(url, {
    headers: { Accept: 'application/json' },
    credentials: 'same-origin',
  })
    .then((response) => {
      if (!response.ok) {
        throw new Error('mega-menu');
      }
      return response.json();
    })
    .then((payload) => {
      const desktop = document.querySelector('[data-mega-menu-desktop]');
      if (desktop && payload.desktop) {
        desktop.innerHTML = payload.desktop;
        initMegaFamilyTabs();
      }

      const slot = document.querySelector('[data-mobile-mega-slot]');
      if (slot && payload.mobile) {
        const wasOpen = !slot.classList.contains('hidden');
        const holder = document.createElement('div');
        holder.innerHTML = payload.mobile.trim();
        const next = holder.firstElementChild;
        if (next) {
          next.setAttribute('data-mobile-mega-slot', '');
          next.classList.toggle('hidden', !wasOpen);
          slot.replaceWith(next);
          initMobileMegaSplit();
        }
      }
    })
    .catch(() => {
      megaMenuLoadPromise = null;
    });

  return megaMenuLoadPromise;
}

function initCartBadgeSync() {
  const register = () => {
    if (typeof Livewire === 'undefined' || window.__cartBadgeSyncBound) {
      return;
    }
    window.__cartBadgeSyncBound = true;
    Livewire.on('cart-count-updated', (payload) => {
      const count = payload && typeof payload === 'object' && 'count' in payload
        ? payload.count
        : payload;
      syncCartBadges(count);
    });
  };

  document.addEventListener('livewire:init', register);
  register();
}

function syncCartBadges(count) {
  const value = Number(count) || 0;
  document.querySelectorAll('[data-cart-count], [data-cart-badge]').forEach((badge) => {
    badge.textContent = value > 0 ? String(value) : '';
    badge.toggleAttribute('hidden', value < 1);
  });
}

function resetMobileMegaSplit() {
  const root = document.querySelector('[data-mobile-mega-split]');
  if (!root) {
    return;
  }
  const firstTab = root.querySelector('[data-mobile-mega-family-tab]');
  if (firstTab) {
    const familyId = firstTab.dataset.mobileMegaFamilyTab;
    root.querySelectorAll('[data-mobile-mega-family-tab]').forEach((tab, index) => {
      tab.classList.toggle('is-active', index === 0);
      tab.setAttribute('aria-selected', index === 0 ? 'true' : 'false');
    });
    root.querySelectorAll('[data-mobile-mega-family-panel]').forEach((panel, index) => {
      const active = index === 0;
      panel.classList.toggle('is-active', active);
      panel.toggleAttribute('hidden', !active);
      if (active) {
        panel.querySelectorAll('.shop-mobile-mega-split__section').forEach((section, sIndex) => {
          section.classList.toggle('is-expanded', sIndex === 0);
          section.querySelector('[data-mobile-mega-section-toggle]')?.setAttribute('aria-expanded', sIndex === 0 ? 'true' : 'false');
        });
      }
    });
    if (familyId) {
      const firstPanel = root.querySelector(`[data-mobile-mega-family-panel="${familyId}"]`);
      firstPanel?.querySelectorAll('.shop-mobile-mega-split__section').forEach((section, sIndex) => {
        section.classList.toggle('is-expanded', sIndex === 0);
      });
    }
  }
}

function initProgTabs() {
  const tabs = document.querySelectorAll('[data-prog-tab]');
  tabs.forEach((tab) => {
    tab.addEventListener('click', () => {
      tabs.forEach((t) => t.classList.remove('active'));
      tab.classList.add('active');
    });
  });
}


function toggleElement(id, show) {
  const el = document.getElementById(id);
  if (!el) return;

  if (id === 'loginModal') {
    const inner = el.querySelector('[data-modal-inner]');
    if (show) {
      el.classList.remove('invisible', 'pointer-events-none');
      el.classList.add('bg-black/60', 'backdrop-blur-sm');
      inner.classList.replace('scale-95', 'scale-100');
      inner.classList.replace('opacity-0', 'opacity-100');
    } else {
      el.classList.remove('bg-black/60', 'backdrop-blur-sm');
      inner.classList.replace('scale-100', 'scale-95');
      inner.classList.replace('opacity-100', 'opacity-0');
      setTimeout(() => el.classList.add('invisible', 'pointer-events-none'), 300);
    }
    return;
  }

  if (id === 'mobileMenu') {
    if (show) {
      loadMegaMenuPanels();
      el.classList.add('is-open');
      document.body.classList.add('mobile-menu-open');
      document.body.style.overflow = 'hidden';
    } else {
      el.classList.remove('is-open');
      document.body.classList.remove('mobile-menu-open');
      document.body.style.overflow = '';
    }
    document.querySelectorAll('[data-open-mobile-menu]').forEach((trigger) => {
      trigger.setAttribute('aria-expanded', show ? 'true' : 'false');
      trigger.classList.toggle('is-active', show);
    });
    return;
  }

  el.classList.toggle('hidden', !show);
  el.classList.toggle('flex', show);
}

function toggleAccordion(id) {
  if (id === 'mobileMegaMenu') {
    loadMegaMenuPanels();
  }

  const menu = document.getElementById(id);
  if (!menu) {
    return;
  }

  const open = menu.classList.contains('hidden');
  menu.classList.toggle('hidden', !open);

  const trigger = menu.previousElementSibling;
  const icon = trigger?.querySelector?.('[data-accordion-icon]');
  icon?.classList.toggle('rotate-180', open);
}

function switchTab(type) {
  const otpBtn = document.getElementById('tabOtpBtn');
  const userBtn = document.getElementById('tabUserBtn');
  const formOtp = document.getElementById('formOtp');
  const formUser = document.getElementById('formUser');
  const active = 'flex-1 py-4 border-b-2 border-brand-green text-brand-green font-bold';
  const idle = 'flex-1 py-4 border-b-2 border-transparent text-gray-500 hover:text-gray-700';

  if (type === 'otp') {
    otpBtn.className = active;
    userBtn.className = idle;
    formOtp.classList.replace('hidden', 'flex');
    formUser.classList.add('hidden');
    formUser.classList.remove('flex');
  } else {
    userBtn.className = active;
    otpBtn.className = idle;
    formUser.classList.replace('hidden', 'flex');
    formOtp.classList.add('hidden');
    formOtp.classList.remove('flex');
  }
}

window.toggleElement = toggleElement;
window.requestCloseLoginModal = requestCloseLoginModal;
window.toggleAccordion = toggleAccordion;
window.resetMobileMegaSplit = resetMobileMegaSplit;
window.resetMobileMegaDrill = resetMobileMegaSplit;
window.switchTab = switchTab;
window.openLoginModal = openLoginModal;
