/* global $, CatalogApp */
$(function () {
  if (!$.fn.turn) {
    $("#errorBox").css("display", "flex");
    return;
  }

  var $modal = $("#category-modal");
  var $list = $("#modal-list");
  var $title = $("#modal-title");
  var $toast = $("#gate-toast");
  var $loading = $("#gate-loading");
  var toastTimer;
  var openingSlug = null;

  function showToast(message) {
    clearTimeout(toastTimer);
    $toast.text(message).addClass("is-visible");
    toastTimer = setTimeout(function () {
      $toast.removeClass("is-visible");
    }, 3200);
  }

  function openModal(group) {
    $title.text(group.title);
    $list.empty();
    group.children.forEach(function (child) {
      var $btn = $("<button>", {
        type: "button",
        class: "modal-item",
        "data-slug": child.slug,
      });
      $btn.append(
        $("<span>", { class: "modal-item__title", text: child.title }),
        $("<span>", { class: "modal-item__arrow", text: "‹" })
      );
      $list.append($btn);
    });
    $modal.addClass("is-open").attr("aria-hidden", "false");
  }

  function closeModal() {
    $modal.removeClass("is-open").attr("aria-hidden", "true");
    $list.empty();
  }

  function openCatalogSlug(slug) {
    if (openingSlug) {
      return;
    }
    openingSlug = slug;
    closeModal();
    $loading.addClass("is-visible");
    var loadWatchdog = setTimeout(function () {
      $loading.removeClass("is-visible");
      showToast("بارگذاری طولانی شد. دوباره امتحان کنید.");
    }, 25000);

    CatalogApp.openCategory(slug)
      .always(function () {
        openingSlug = null;
        clearTimeout(loadWatchdog);
        $loading.removeClass("is-visible");
      })
      .fail(function (err) {
        if (err && err.reason === "empty") {
          showToast("فعلاً محصولی برای این دسته در داده استاتیک نیست.");
        } else if (err && err.reason === "init") {
          showToast("کتاب کاتالوگ دوباره ساخته نشد. یک‌بار صفحه را رفرش کنید.");
        } else {
          showToast("خطا در بارگذاری کاتالوگ این دسته.");
        }
      });
  }

  function openGroup(group) {
    if (group.children && group.children.length === 1) {
      openCatalogSlug(group.children[0].slug);
      return;
    }

    openModal(group);
  }

  function prefetchGroupChildren(group) {
    if (!group.children || !CatalogApp.prefetchCategoryJson) {
      return;
    }

    group.children.forEach(function (child) {
      CatalogApp.prefetchCategoryJson(child.slug);
    });
  }

  $("#modal-close").on("click", closeModal);
  $modal.on("click", function (e) {
    if (e.target === $modal[0]) closeModal();
  });

  $list.on("click", ".modal-item", function () {
    openCatalogSlug($(this).data("slug"));
  });

  $.getJSON("data/categories.json?v=20251203-divider")
    .done(function (data) {
      var $grid = $("#gate-grid");
      data.groups.forEach(function (group) {
        var $card = $("<button>", {
          type: "button",
          class: "gate-card",
          "data-group-id": group.id,
        });
        $card.append(
          $("<span>", { class: "gate-card__icon", text: group.icon || "📦" }),
          $("<span>", { class: "gate-card__title", text: group.title }),
          $("<span>", { class: "gate-card__subtitle", text: group.subtitle || "" }),
          $("<span>", { class: "gate-card__cta", text: "مشاهده زیرمجموعه‌ها ←" })
        );
        $card.on("click", function () {
          openGroup(group);
        });
        $card.on("mouseenter touchstart", function () {
          prefetchGroupChildren(group);
        });
        $grid.append($card);
      });

      var prefetchIndex = 0;
      data.groups.forEach(function (group) {
        if (!group.children) {
          return;
        }
        group.children.forEach(function (child) {
          var delay = prefetchIndex * 60;
          prefetchIndex += 1;
          setTimeout(function () {
            prefetchGroupChildren({ children: [child] });
          }, delay);
        });
      });
    })
    .fail(function () {
      showToast("فایل دسته‌بندی‌ها بارگذاری نشد.");
    });
});