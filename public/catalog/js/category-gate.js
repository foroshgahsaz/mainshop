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

  $("#modal-close").on("click", closeModal);
  $modal.on("click", function (e) {
    if (e.target === $modal[0]) closeModal();
  });

  $list.on("click", ".modal-item", function () {
    var slug = $(this).data("slug");
    closeModal();
    $loading.addClass("is-visible");
    CatalogApp.openCategory(slug)
      .always(function () {
        $loading.removeClass("is-visible");
      })
      .fail(function (err) {
        if (err && err.reason === "empty") {
          showToast("فعلاً محصولی برای این دسته در داده استاتیک نیست.");
        } else {
          showToast("خطا در بارگذاری کاتالوگ این دسته.");
        }
      });
  });

  $.getJSON("data/categories.json")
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
          openModal(group);
        });
        $grid.append($card);
      });
    })
    .fail(function () {
      showToast("فایل دسته‌بندی‌ها بارگذاری نشد.");
    });
});