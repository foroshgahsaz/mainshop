/* global $ */
var CatalogApp = (function () {
  var $book = $("#book");
  var turnReady = false;
  var loaderPollTimer = null;
  var productJsonCache = {};
  var pendingJsonLoads = {};

  function escapeHtml(text) {
    return String(text)
      .replace(/&/g, "&amp;")
      .replace(/</g, "&lt;")
      .replace(/>/g, "&gt;")
      .replace(/"/g, "&quot;");
  }

  function resolveAssetUrl(url) {
    if (!url) {
      return "";
    }
    if (/^https?:\/\//i.test(url)) {
      return url;
    }
    return url.replace(/^\//, "");
  }

  function stopLoaderPoll() {
    if (loaderPollTimer) {
      clearInterval(loaderPollTimer);
      loaderPollTimer = null;
    }
  }

  function destroyTurn() {
    stopLoaderPoll();
    if ($book.length && $.fn.turn) {
      try {
        var turnData = $book.data();
        if (turnData && (turnData.totalPages || turnData.pages)) {
          $book.turn("destroy");
        }
      } catch (e) {}
    }
    $book.empty().removeClass("ready").removeAttr("style");
    turnReady = false;
  }

  function showProductPhotoLoader($photo) {
    $photo.find(".product-photo__loader").removeClass("is-hidden");
    $photo.find("img.product-img").removeClass("is-loaded");
  }

  function hideProductPhotoLoader($photo) {
    $photo.find(".product-photo__loader").addClass("is-hidden");
    $photo.find("img.product-img").addClass("is-loaded");
  }

  function syncProductPhotoLoader($photo) {
    var $img = $photo.find("img.product-img");
    var $loader = $photo.find(".product-photo__loader");

    if (!$img.length || !$loader.length) {
      return;
    }

    var el = $img.get(0);

    if (el.naturalWidth > 0) {
      hideProductPhotoLoader($photo);
      return;
    }

    showProductPhotoLoader($photo);

    if (!el.complete) {
      return;
    }

    hideProductPhotoLoader($photo);
  }

  function setProductMainImage($photo, src) {
    var $img = $photo.find("img.product-img");
    var el = $img.get(0);
    if (!el || !src) {
      return;
    }

    showProductPhotoLoader($photo);

    var timedOut = false;
    var timer = setTimeout(function () {
      timedOut = true;
      settle();
    }, 15000);

    function settle() {
      clearTimeout(timer);
      hideProductPhotoLoader($photo);
      $img.off("load.catalogImg error.catalogImg", settle);
    }

    $img.on("load.catalogImg error.catalogImg", settle);

    var resolved = resolveAssetUrl(src);
    if (el.getAttribute("src") !== resolved) {
      el.setAttribute("src", resolved);
    }

    if (!timedOut && el.complete && el.naturalWidth > 0) {
      settle();
    }
  }

  function prefetchProductImages(data) {
    var i;
    var j;
    var urls;
    var seen = {};
    var products = data.products || [];

    for (i = 0; i < products.length; i++) {
      urls = productMainImages(products[i]).concat(
        productThumbImages(products[i], productMainImages(products[i]))
      );
      for (j = 0; j < urls.length; j++) {
        if (!urls[j] || seen[urls[j]]) {
          continue;
        }
        seen[urls[j]] = true;
        var img = new Image();
        img.decoding = "async";
        img.src = resolveAssetUrl(urls[j]);
      }
    }

    if (data.dividerImage && !seen[data.dividerImage]) {
      var hero = new Image();
      hero.src = resolveAssetUrl(data.dividerImage);
    }
  }

  function refreshAllProductLoaders() {
    var pending = 0;

    $book.find(".product-photo").each(function () {
      var $photo = $(this);
      var $loader = $photo.find(".product-photo__loader");

      if (!$loader.length || $loader.hasClass("is-hidden")) {
        return;
      }

      pending++;
      syncProductPhotoLoader($photo);
    });

    if (pending === 0) {
      stopLoaderPoll();
    }
  }

  function startLoaderPoll() {
    stopLoaderPoll();
    refreshAllProductLoaders();
    loaderPollTimer = setInterval(refreshAllProductLoaders, 120);
  }

  function coverPage(groupTitle, categoryTitle) {
    return (
      '<div class="page cover">' +
      '<div class="page-inner"><div class="cover-inner">' +
      '<div class="logo logo--wide"><img src="assets/hooman-tejarat-etemad-logo.png" alt="هومن تجارت اعتماد"></div>' +
      '<div class="brand brand--hte">هومن تجارت اعتماد</div>' +
      "<h2>" + escapeHtml(categoryTitle) + "</h2>" +
      '<div class="line"></div>' +
      '<p>' + escapeHtml(groupTitle) + "</p>" +
      "<p>کاتالوگ دیجیتال محصولات</p>" +
      "</div></div></div>"
    );
  }

  function categoryDivider(data) {
    var hero =
      data.dividerImage
        ? '<div class="category-hero" aria-hidden="true"><img src="' +
          escapeHtml(resolveAssetUrl(data.dividerImage)) +
          '" alt=""></div>'
        : "";
    var heroClass = data.dividerImage ? " category--has-hero" : "";
    return (
      '<div class="page category bordered' +
      heroClass +
      '">' +
      '<div class="page-inner">' +
      hero +
      '<div class="category-inner">' +
      '<div class="num">01</div>' +
      "<h2>" + escapeHtml(data.title) + "</h2>" +
      "<p>" + escapeHtml(data.groupTitle) + "</p>" +
      "</div></div></div>"
    );
  }

  function productMainImages(product) {
    if (product.images && product.images.length) {
      return product.images;
    }
    if (product.image) {
      return [product.image];
    }
    return [];
  }

  function productThumbImages(product, mainImages) {
    if (product.images_thumb && product.images_thumb.length) {
      return product.images_thumb;
    }
    return mainImages;
  }

  function productGalleryHtml(product) {
    var mainImages = productMainImages(product);
    if (mainImages.length <= 1) {
      return "";
    }
    var thumbImages = productThumbImages(product, mainImages);
    var html = '<div class="product-gallery-thumbs" role="list">';
    var i;
    for (i = 0; i < mainImages.length; i++) {
      var thumbSrc = thumbImages[i] || mainImages[i];
      html +=
        '<button type="button" class="product-gallery-thumbs__item' +
        (i === 0 ? " is-active" : "") +
        '" role="listitem" data-gallery-src="' +
        escapeHtml(resolveAssetUrl(mainImages[i])) +
        '">' +
        '<img src="' +
        escapeHtml(resolveAssetUrl(thumbSrc)) +
        '" alt="" decoding="async">' +
        "</button>";
    }
    return html + "</div>";
  }

  function productPage(product, index) {
    var mainImages = productMainImages(product);
    var mainImage = mainImages.length ? mainImages[0] : product.image || "";
    var gallery = productGalleryHtml(product);
    return (
      '<div class="page product bordered">' +
      '<div class="page-inner">' +
      '<div class="product-photo">' +
      '<div class="product-photo__loader" role="status" aria-live="polite">' +
      '<span class="product-photo__spinner" aria-hidden="true"></span>' +
      '<span class="product-photo__load-text">در حال بارگذاری…</span>' +
      "</div>" +
      '<img class="product-img" src="' +
      escapeHtml(resolveAssetUrl(mainImage)) +
      '" alt="' +
      escapeHtml(product.title) +
      '" decoding="async">' +
      "</div>" +
      gallery +
      "<h3>" +
      escapeHtml(product.title) +
      "</h3>" +
      "</div>" +
      '<span class="pno">' +
      String(index).padStart(2, "0") +
      "</span></div>"
    );
  }

  function bindProductImageWatchers() {
    if (bindProductImageWatchers.done) {
      return;
    }
    bindProductImageWatchers.done = true;

    var bookEl = $book[0];
    if (!bookEl) {
      return;
    }

    function onImgEvent(e) {
      var target = e.target;
      if (
        !target ||
        !target.classList ||
        !target.classList.contains("product-img")
      ) {
        return;
      }
      syncProductPhotoLoader($(target).closest(".product-photo"));
    }

    bookEl.addEventListener("load", onImgEvent, true);
    bookEl.addEventListener("error", onImgEvent, true);
  }

  function finalPage() {
    return (
      '<div class="page final">' +
      '<div class="page-inner"><div class="final-inner">' +
      '<div class="logo logo--wide"><img src="assets/hooman-tejarat-etemad-logo.png" alt="هومن تجارت اعتماد"></div>' +
      "<h2>هومن تجارت اعتماد</h2>" +
      "<p>پایان کاتالوگ این دسته</p>" +
      "</div></div></div>"
    );
  }

  function buildBookHtml(data) {
    var html = coverPage(data.groupTitle, data.title) + categoryDivider(data);
    var i;
    for (i = 0; i < data.products.length; i++) {
      html += productPage(data.products[i], i + 2);
    }
    html += finalPage();
    return html;
  }

  function layoutSize() {
    var isMobile = window.innerWidth < 768;
    var w;
    var h;
    if (isMobile) {
      var insetTop = 8;
      var insetBottom = 56 + 8;
      var availH = window.innerHeight - insetTop - insetBottom;
      w = Math.min(window.innerWidth - 16, 480);
      h = Math.min(availH, Math.round(w * 1.36));
    } else {
      h = Math.min(window.innerHeight - 120, 720);
      w = Math.min(window.innerWidth - 120, Math.round(h * 1.52));
    }
    return { w: Math.floor(w), h: Math.floor(h), isMobile: isMobile };
  }

  function initTurn() {
    if (!$.fn.turn) {
      $("#errorBox").css("display", "flex");
      return;
    }

    var dims = layoutSize();
    $book.turn({
      width: dims.w,
      height: dims.h,
      display: dims.isMobile ? "single" : "double",
      direction: "rtl",
      autoCenter: true,
      gradients: true,
      acceleration: false,
      elevation: 50,
      duration: 750,
      turnCorners: "tl,tr",
    });
    $book.addClass("ready");
    turnReady = true;

    $("#pageTotal").text($book.turn("pages"));
    $("#pageNow").text($book.turn("page") || 1);
  }

  function resizeTurn() {
    if (!turnReady) return;
    var dims = layoutSize();
    var currentDisplay = $book.turn("display");
    var wanted = dims.isMobile ? "single" : "double";
    if (currentDisplay !== wanted) {
      $book.turn("display", wanted);
    }
    $book.turn("size", dims.w, dims.h);
    $book.turn("center");
  }

  function bindChromeOnce() {
    if (bindChromeOnce.done) return;
    bindChromeOnce.done = true;

    bindProductImageWatchers();

    function onGalleryThumbActivate(e) {
      e.preventDefault();
      e.stopPropagation();
      var $btn = $(e.currentTarget);
      var src = $btn.attr("data-gallery-src");
      if (!src) {
        return;
      }
      var $page = $btn.closest(".page.product");
      var $photo = $page.find(".product-photo");
      $page.find(".product-gallery-thumbs__item").removeClass("is-active");
      $btn.addClass("is-active");
      setProductMainImage($photo, src);
    }

    $book.on("click", ".product-gallery-thumbs__item", onGalleryThumbActivate);

    $book.on("touchstart", ".product-gallery-thumbs, .product-gallery-thumbs__item", function (e) {
      e.stopPropagation();
    });

    $("#next").on("click", function (e) {
      e.preventDefault();
      if (turnReady) $book.turn("next");
    });

    $("#prev").on("click", function (e) {
      e.preventDefault();
      if (turnReady) $book.turn("previous");
    });

    $book.on("turned", function (e, page) {
      var p = parseInt(page, 10);
      if (!p || p < 1) {
        p = $book.turn("page") || 1;
      }
      $("#pageNow").text(p);
      $("#pageTotal").text($book.turn("pages"));
      refreshAllProductLoaders();
    });

    $(document).on("keydown", function (e) {
      if (!$("body").hasClass("mode-catalog")) return;
      if (e.key === "ArrowLeft") $book.turn("next");
      if (e.key === "ArrowRight") $book.turn("previous");
    });

    var resizeTimer;
    $(window).on("resize orientationchange", function () {
      clearTimeout(resizeTimer);
      resizeTimer = setTimeout(resizeTurn, 200);
    });

    $("#full").on("click", function (e) {
      e.preventDefault();
      try {
        if (document.fullscreenElement) {
          document.exitFullscreen();
          return;
        }
        var target = document.documentElement;
        if (target.requestFullscreen) {
          target.requestFullscreen({ navigationUI: "hide" });
        } else if (target.webkitRequestFullscreen) {
          target.webkitRequestFullscreen();
        }
      } catch (err) {
        document.body.classList.toggle("pseudo-fullscreen");
      }
    });

    $("#btn-categories").on("click", function (e) {
      e.preventDefault();
      CatalogApp.showGate();
    });
  }

  function showCatalog() {
    $("body").removeClass("mode-gate").addClass("mode-catalog");
  }

  function showGate() {
    stopLoaderPoll();
    destroyTurn();
    $("body").removeClass("mode-catalog").addClass("mode-gate");
  }

  function fetchCategoryJson(slug) {
    return $.getJSON("data/products/" + slug + ".json");
  }

  function prefetchCategoryJson(slug) {
    if (!slug || productJsonCache[slug]) {
      return;
    }

    fetchCategoryJson(slug).done(function (data) {
      productJsonCache[slug] = data;
    });
  }

  function loadCategoryJson(slug) {
    if (productJsonCache[slug]) {
      return $.Deferred().resolve(productJsonCache[slug]).promise();
    }
    if (pendingJsonLoads[slug]) {
      return pendingJsonLoads[slug];
    }

    var req = fetchCategoryJson(slug).done(function (data) {
      productJsonCache[slug] = data;
    });
    pendingJsonLoads[slug] = req;
    req.always(function () {
      delete pendingJsonLoads[slug];
    });
    return req;
  }

  function mountCategoryBook(data) {
    destroyTurn();
    $book.html(buildBookHtml(data));
    showCatalog();
    initTurn();
    $book.turn("page", 1);
    $("#pageTotal").text($book.turn("pages"));
    $("#pageNow").text($book.turn("page") || 1);
    startLoaderPoll();
    prefetchProductImages(data);
  }

  function openCategory(slug) {
    bindChromeOnce();
    var def = $.Deferred();
    loadCategoryJson(slug)
      .done(function (data) {
        if (!data || !data.products || !data.products.length) {
          def.reject({ reason: "empty", slug: slug });
          return;
        }

        try {
          mountCategoryBook(data);
          def.resolve(data);
        } catch (err) {
          def.reject({ reason: "init", slug: slug, error: err });
        }
      })
      .fail(function (xhr) {
        def.reject({ reason: "fetch", slug: slug, xhr: xhr });
      });
    return def.promise();
  }

  return {
    openCategory: openCategory,
    prefetchCategoryJson: prefetchCategoryJson,
    showGate: showGate,
    showCatalog: showCatalog,
  };
})();