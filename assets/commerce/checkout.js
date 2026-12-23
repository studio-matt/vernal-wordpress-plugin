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

  $(document.body).on("click", "#vernal_commerce_apply_coupon", function (event) {
    event.preventDefault();
    var code = $("#vernal_commerce_coupon_code").val();
    if (!code) {
      return;
    }
    var stored = preserveCheckoutFields();
    var $native = $("form.checkout_coupon input[name='coupon_code']");
    if ($native.length) {
      $native.val(code);
      $("form.checkout_coupon").trigger("submit");
    } else {
      $("form.checkout").append(
        $("<input>", { type: "hidden", name: "coupon_code", value: code })
      );
      $(document.body).trigger("update_checkout");
    }
    window.setTimeout(function () {
      restoreCheckoutFields(stored);
    }, 400);
  });

  $(document.body).on("updated_checkout", function () {
    var $coupon = $("#vernal-commerce-coupon");
    if ($coupon.length && !$coupon.is(":visible")) {
      $coupon.show();
    }
  });
})(jQuery);
