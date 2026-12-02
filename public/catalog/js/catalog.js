/* global $ */
var CatalogApp = (function () {
  var $book = $("#book");
  var turnReady = false;

  function escapeHtml(text) {
    return String(text)
      .replace(/&/g, "&amp;")
      .replace(/</g, "&lt;")
      .replace(/>/g, "&gt;")
      .replace(/"/g, "&quot;");
  }

  function destroyTurn() {
    if ($book.data() && $book.data().totalPages) {
      try {
        $book.turn("destroy");
      } catch (e) {}
    }
    $book.empty().removeClass("ready");
    turnReady = false;
  }

  function coverPage(groupTitle, categoryTitle) {
    return (
      '<div class="page cover">' +
      '<div class="page-inner"><div class="cover-inner">' +
      '<div class="logo logo--wide"><img src="assets/hooman-tejarat-etemad-logo.jpg" alt="هومن تجارت اعتماد"></div>' +
      '<div class="brand brand--hte">هومن تجارت اعتماد</div>' +
      "<h2>" + escapeHtml(categoryTitle) + "</h2>" +
      '<div class="line"></div>' +
      '<p>' + escapeHtml(groupTitle) + "</p>" +
      "<p>کاتالوگ دیجیتال محصولات</p>" +
      "</div></div></div>"
    );
  }

  function categoryDivider(data) {
    return (
      '<div class="page category bordered">' +
      '<div class="page-inner"><div class="category-inner">' +
      '<div class="num">01</div>' +
      "<h2>" + escapeHtml(data.title) + "</h2>" +
      "<p>" + escapeHtml(data.groupTitle) + "</p>" +
      "</div></div></div>"
    );
  }

  function productViewLink(product) {
    if (!product.url) {
      return "";
    }
    return (
      '<a class="product-view-link" href="' +
      escapeHtml(product.url) +
      '" target="_blank" rel="noopener noreferrer">مشاهده محصول</a>'
    );
  }

  function productPage(product, index) {
    var priceBlock = product.price
      ? '<div class="price-line">' + escapeHtml(product.price) + "</div>"
      : "";
    var viewLink = productViewLink(product);
    return (
      '<div class="page product bordered">' +
      '<div class="page-inner">' +
      '<div class="product-photo">' +
      '<div class="product-photo__loader" role="status" aria-live="polite">' +
      '<span class="product-photo__spinner" aria-hidden="true"></span>' +
      '<span class="product-photo__load-text">در حال بارگذاری…</span>' +
      "</div>" +
      '<img class="product-img" src="' +
      escapeHtml(product.image) +
      '" alt="' +
      escapeHtml(product.title) +
      '" decoding="async">' +
      "</div>" +
      "<h3>" +
      escapeHtml(product.title) +
      "</h3>" +
      priceBlock +
      viewLink +
      "</div>" +
      '<span class="pno">' +
      String(index).padStart(2, "0") +
      "</span></div>"
    );
  }

  function settleProductPhoto($photo) {
    if ($photo.data("catalogImgSettled")) {
      return;
    }

    var $img = $photo.find(".product-img");
    var $loader = $photo.find(".product-photo__loader");

    if (!$img.length) {
      return;
    }

    function markDone() {
      $photo.data("catalogImgSettled", true);
      $loader.addClass("is-hidden");
      $img.addClass("is-loaded");
    }

    var el = $img.get(0);

    if (el.complete) {
      markDone();
      return;
    }

    $img.one("load error", markDone);
  }

  function wireProductImages($root) {
    $root.find(".product-photo").each(function () {
      settleProductPhoto($(this));
    });
  }

  function kickVisibleProductImageLoads() {
    if (!turnReady) {
      return;
    }

    var view = $book.turn("view");
    var pages = [];

    if ($.isArray(view)) {
      pages = view;
    } else if (typeof view === "number") {
      pages = [view];
    }

    pages.forEach(function (pageNum) {
      if (!pageNum) {
        return;
      }

      var $page = $book.find(".page").eq(pageNum - 1);
      if (!$page.length) {
        return;
      }

      $page.find(".product-photo").each(function () {
        var $photo = $(this);
        var $img = $photo.find(".product-img");
        var el = $img.get(0);

        if (!el || $photo.data("catalogImgSettled")) {
          return;
        }

        var src = el.getAttribute("src");
        if (src) {
          el.src = "";
          el.src = src;
        }

        settleProductPhoto($photo);
      });
    });
  }

  function finalPage() {
    return (
      '<div class="page final">' +
      '<div class="page-inner"><div class="final-inner">' +
      '<div class="logo logo--wide"><img src="assets/hooman-tejarat-etemad-logo.jpg" alt="هومن تجارت اعتماد"></div>' +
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
      w = Math.min(window.innerWidth - 24, 480);
      h = Math.min(window.innerHeight - 108, Math.round(w * 1.38));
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
      kickVisibleProductImageLoads();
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
    destroyTurn();
    $("body").removeClass("mode-catalog").addClass("mode-gate");
  }

  function openCategory(slug) {
    bindChromeOnce();
    var def = $.Deferred();
    $.getJSON("data/products/" + slug + ".json")
      .done(function (data) {
        if (!data.products || !data.products.length) {
          def.reject({ reason: "empty", slug: slug });
          return;
        }
        destroyTurn();
        $book.html(buildBookHtml(data));
        initTurn();
        showCatalog();
        $book.turn("page", 1);
        $("#pageTotal").text($book.turn("pages"));
        $("#pageNow").text($book.turn("page") || 1);
        wireProductImages($book);
        setTimeout(function () {
          kickVisibleProductImageLoads();
          wireProductImages($book);
        }, 50);
        def.resolve(data);
      })
      .fail(function (xhr) {
        def.reject({ reason: "fetch", slug: slug, xhr: xhr });
      });
    return def.promise();
  }

  return {
    openCategory: openCategory,
    showGate: showGate,
    showCatalog: showCatalog,
  };
})();