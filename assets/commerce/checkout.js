(function ($) {
  function preserveCheckoutFields() {
    var stored = {};
    $("form.checkout")
      .find("input, select, textarea")
      .each(function () {
        var name = this.name;
        if (!name || this.type === "hidden") {
          return;
        }
        stored[name] = $(this).val();
      });
    return stored;
  }

  function restoreCheckoutFields(stored) {
    Object.keys(stored || {}).forEach(function (name) {
      var $field = $("form.checkout").find("[name='" + name.replace(/'/g, "\\'") + "']");
      if ($field.length && !$field.val()) {
        $field.val(stored[name]);
      }
    });
  }

  function showCouponNotice(html) {
    $(".vernal-commerce-coupon-notice").remove();
    if (!html) {
      return;
    }
    var $notice = $('<div class="vernal-commerce-coupon-notice" role="alert"></div>').html(html);
    $("#vernal-commerce-coupon").after($notice);
  }

  function applyCoupon(code) {
    var nonce =
      (window.wc_checkout_params && window.wc_checkout_params.apply_coupon_nonce) ||
      "";
    return $.ajax({
      type: "POST",
      url: (window.wc_checkout_params && window.wc_checkout_params.wc_ajax_url
        ? window.wc_checkout_params.wc_ajax_url.toString().replace("%%endpoint%%", "apply_coupon")
        : "/?wc-ajax=apply_coupon"),
      data: {
        security: nonce,
        coupon_code: code,
      },
    });
  }

  $(document.body).on("click", "#vernal_commerce_apply_coupon", function (event) {
    event.preventDefault();
    var code = $("#vernal_commerce_coupon_code").val();
    if (!code) {
      return;
    }
    var stored = preserveCheckoutFields();
    applyCoupon(code)
      .done(function (response) {
        showCouponNotice(response);
        $(document.body).trigger("update_checkout");
      })
      .fail(function (xhr) {
        showCouponNotice(xhr.responseText || "Coupon could not be applied.");
      })
      .always(function () {
        window.setTimeout(function () {
          restoreCheckoutFields(stored);
        }, 400);
      });
  });

  function syncSummaryTotal() {
    var total = $(".order-total .amount, .order-total .woocommerce-Price-amount").first().text();
    if (total) {
      $(".vernal-commerce-summary-total").text(total);
    }
  }

  function placeContactAndDelivery() {
    var $email = $("#billing_email_field");
    var $phone = $("#billing_phone_field");
    if ($email.length && $phone.length) {
      $email.after($phone);
    }
    var $heading = $(".vernal-commerce-section-delivery");
    var $name = $("#billing_first_name_field");
    if ($heading.length && $name.length) {
      $name.before($heading);
    }
  }

  $(document.body).on("click", "#vernal-commerce-summary-toggle", function () {
    var open = $(this).attr("aria-expanded") === "true";
    $(this).attr("aria-expanded", open ? "false" : "true");
    $("body").toggleClass("vernal-commerce-summary-open", !open);
    $(this).find("span").first().text(open ? "Show order summary" : "Hide order summary");
  });

  $(document.body).on("updated_checkout", function () {
    var $coupon = $("#vernal-commerce-coupon");
    if ($coupon.length && !$coupon.is(":visible")) {
      $coupon.show();
    }
    syncSummaryTotal();
    placeContactAndDelivery();
  });

  $(document.body).on("country_to_state_changed", placeContactAndDelivery);

  function placeCartUpdateButton() {
    var $actions = $("form.woocommerce-cart-form td.actions");
    var $update = $actions.find('button[name="update_cart"]').closest("p");
    var $coupon = $actions.find(".coupon");
    if ($update.length && $coupon.length && !$update.next().is($coupon)) {
      $coupon.before($update);
    }
  }

  $(document.body).on("updated_wc_div updated_cart_totals", placeCartUpdateButton);

  $(function () {
    syncSummaryTotal();
    placeContactAndDelivery();
    placeCartUpdateButton();
  });

  syncSummaryTotal();
  placeContactAndDelivery();
  placeCartUpdateButton();
})(jQuery);
