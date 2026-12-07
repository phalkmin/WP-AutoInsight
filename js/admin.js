jQuery(document).ready(function ($) {
  // ── Auto-save ──────────────────────────────────────────────────────────────
  var $abccIndicator = $('#abcc-autosave-indicator');

  var abccHideTimer = null;

  function abccToastShow(stateClass, text) {
    clearTimeout(abccHideTimer);
    $abccIndicator
      .removeClass('abcc-saving abcc-saved abcc-error')
      .text(text)
      .addClass(stateClass);
  }

  function abccToastHide(delay) {
    abccHideTimer = setTimeout(function () {
      $abccIndicator.removeClass('abcc-saving abcc-saved abcc-error');
    }, delay);
  }

  function abccShowSaving() {
    abccToastShow('abcc-saving', abccAdmin.i18n.saving || 'Saving\u2026');
  }

  function abccShowSaved() {
    abccToastShow('abcc-saved', abccAdmin.i18n.saved || 'Saved \u2713');
    abccToastHide(2500);
  }

  function abccShowError() {
    abccToastShow('abcc-error', abccAdmin.i18n.saveFailed || 'Save failed \u2717');
    abccToastHide(4000);
  }

  function abccAutosaveSetting(key, value) {
    abccShowSaving();
    $.post(ajaxurl, {
      action: 'abcc_autosave_setting',
      nonce: abccAdmin.nonce,
      key: key,
      value: value
    }).done(function (response) {
      if (response.success) {
        abccShowSaved();
      } else {
        abccShowError();
      }
    }).fail(function () {
      abccShowError();
    });
  }

  // Attach to any field with data-autosave-key attribute. One timer per key, so two
  // quick changes to different fields both reach the server.
  var abccAutosaveTimers = {};
  $(document).on('change', '[data-autosave-key]', function () {
    var $field = $(this);
    var key    = $field.data('autosave-key');
    var value  = $field.is(':checkbox') ? ($field.is(':checked') ? '1' : '0') : $field.val();

    clearTimeout(abccAutosaveTimers[key]);
    abccAutosaveTimers[key] = setTimeout(function () {
      abccAutosaveSetting(key, value);
    }, 800);

    // A custom tone only applies while the dropdown says "custom"; typing one selects it.
    if (key === 'custom_tone' && $.trim(value) !== '') {
      var $tone = $('#openai_tone');
      if ($tone.length && $tone.val() !== 'custom') {
        $tone.val('custom').trigger('change');
      }
    }
  });
  // ── End Auto-save ──────────────────────────────────────────────────────────

  // ── Unsaved-changes warning (scheduling fields only) ──────────────────────
  // Fields with data-dirty-watch are submit-only (scheduling frequency, email
  // notifications). JS watches them and fires beforeunload if user navigates away.
  var abccDirty = false;

  $(document).on('change', '[data-dirty-watch]', function () {
    abccDirty = true;
  });

  $(document).on('submit', 'form', function () {
    abccDirty = false;
  });

  $(window).on('beforeunload', function () {
    if (abccDirty) {
      return '';
    }
  });
  // ── End Unsaved-changes warning ────────────────────────────────────────────

  let abccJobRefreshTimer = null;
  let abccActiveRunId = "";

  function abccEscapeHtml(value) {
    return $("<div>").text(value).html();
  }

  function refreshJobLog(runId) {
    const effectiveRunId = typeof runId !== "undefined" ? runId : abccActiveRunId;

    if (!$("#abcc-job-log-body").length) {
      return;
    }

    $.post(ajaxurl, {
      action: "abcc_get_job_log",
      nonce: abccAdmin.nonce,
      run_id: effectiveRunId || "",
      status_filter: $("#abcc-job-filter").length ? $("#abcc-job-filter").val() : "",
    }).done(function (response) {
      if (response.success && response.data.html) {
        $("#abcc-job-log-body").html(response.data.html);
      }
    });
  }

  function scheduleJobLogRefresh() {
    if (abccJobRefreshTimer) {
      window.clearInterval(abccJobRefreshTimer);
      abccJobRefreshTimer = null;
    }

    if (!$("#abcc-job-auto-refresh").length || !$("#abcc-job-auto-refresh").is(":checked")) {
      return;
    }

    abccJobRefreshTimer = window.setInterval(function () {
      refreshJobLog();
    }, 10000);
  }

  function pollJob(jobId, callbacks) {
    // Shared capped poller (abcc-ui.js) plus this file's refreshJobLog side effect.
    const options = callbacks || {};
    const wrappedUpdate = options.onUpdate;

    options.nonce = abccAdmin.nonce;
    options.onUpdate = function (job) {
      if (wrappedUpdate) {
        wrappedUpdate(job);
      }
      refreshJobLog();
    };

    abcc.pollJob(jobId, options);
  }

  $("#abcc-job-refresh").on("click", function () {
    refreshJobLog();
  });

  $("#abcc-job-filter").on("change", function () {
    refreshJobLog();
  });

  $("#abcc-job-auto-refresh").on("change", function () {
    scheduleJobLogRefresh();
  });

  $(document).on("click", ".abcc-copy-error", function () {
    const $button = $(this);
    const errorText = $button.data("error") || "";

    if (!errorText) {
      return;
    }

    const afterCopy = function () {
      const originalText = $button.text();
      $button.text(abccAdmin.i18n.copied);
      window.setTimeout(function () {
        $button.text(originalText);
      }, 1500);
    };

    if (navigator.clipboard && navigator.clipboard.writeText) {
      navigator.clipboard.writeText(errorText).then(afterCopy);
      return;
    }

    const $temp = $("<textarea>").val(errorText).appendTo("body").select();
    document.execCommand("copy");
    $temp.remove();
    afterCopy();
  });

  scheduleJobLogRefresh();

  // Initialize Select2 where available for existing admin fields.
  if ($.fn.select2) {
    $(".wpai-category-select, .wpai-post-type-select, .abcc-category-select").select2();
  }

  // Handle custom tone input visibility
  // Image style: show the free-text field only for "Custom…".
  $("#abcc_image_style").on("change", function () {
    $("#abcc-image-style-custom-wrapper").toggle($(this).val() === "custom");
  });

  $("#openai_tone").on("change", function () {
    var customContainer = $("#abcc-custom-tone-wrapper");
    if ($(this).val() === "custom") {
      customContainer.show();
    } else {
      customContainer.hide();
    }
  });

  // Enhanced model card click handling
  $(".model-card").on("click", function (e) {
    e.preventDefault();

    const $clickedCard = $(this);
    const $radioButton = $clickedCard.find('input[type="radio"]');

    // Don't do anything if clicking on a disabled card
    if ($clickedCard.hasClass("disabled")) {
      return;
    }

    // Remove selected class from all cards with animation
    $(".model-card.selected").removeClass("selected");

    // Add selected class to clicked card
    $clickedCard.addClass("selected just-selected");

    // Remove the animation class after animation completes
    setTimeout(() => {
      $clickedCard.removeClass("just-selected");
    }, 300);

    // Check the radio button
    $radioButton.prop("checked", true);

    // Trigger change event for any other scripts that might be listening
    $radioButton.trigger("change");

    // Optional: Show a subtle notification
    showModelSelectedNotification($clickedCard.find("h4").text());

    // Scroll the card into view when it is not fully visible.
    const cardTop = $clickedCard.offset().top;
    const windowTop = $(window).scrollTop();
    const windowHeight = $(window).height();

    if (cardTop < windowTop || cardTop > windowTop + windowHeight - 100) {
      $("html, body").animate(
        {
          scrollTop: cardTop - 100,
        },
        300,
      );
    }
  });

  // Handle keyboard navigation for accessibility
  $(".model-card").on("keydown", function (e) {
    if (e.key === "Enter" || e.key === " ") {
      e.preventDefault();
      $(this).click();
    }
  });

  // Initialize selected state based on checked radio button
  $('.model-card input[type="radio"]:checked')
    .closest(".model-card")
    .addClass("selected");

  // Make model cards focusable for keyboard navigation
  $(".model-card").attr("tabindex", "0");

  // Optional: Add a subtle notification when model is selected
  function showModelSelectedNotification(modelName) {
    // Remove any existing notification
    $(".model-selection-notice").remove();

    // Create and show new notification (use DOM methods to avoid XSS via template literals).
    const $notice = $("<div>").addClass("model-selection-notice").css({
      position: "fixed",
      top: "20px",
      right: "20px",
      background: "#2271b1",
      color: "white",
      padding: "12px 16px",
      borderRadius: "6px",
      boxShadow: "0 4px 12px rgba(0,0,0,0.15)",
      zIndex: 10000,
      fontSize: "14px",
      opacity: 0,
      transform: "translateX(100%)",
      transition: "all 0.3s ease",
    });
    $("<strong>").text(abcc.i18n("selected") + " ").appendTo($notice);
    $notice.append(document.createTextNode(modelName));

    $("body").append($notice);

    // Trigger animation
    setTimeout(() => {
      $notice.css({
        opacity: 1,
        transform: "translateX(0)",
      });
    }, 10);

    // Auto-hide after 3 seconds
    setTimeout(() => {
      $notice.css({
        opacity: 0,
        transform: "translateX(100%)",
      });

      setTimeout(() => {
        $notice.remove();
      }, 300);
    }, 3000);
  }

  // Add visual feedback for form submission
  $("form").on("submit", function (e) {
    const $submitButton = $(this).find(
      'input[type="submit"], button[type="submit"]',
    );
    const originalText = $submitButton.val() || $submitButton.text();

    // A disabled submitter is dropped from the form data, which would lose
    // named actions such as "Remove saved key". Carry it as a hidden field.
    const submitter = e.originalEvent && e.originalEvent.submitter;
    if (submitter && submitter.name) {
      $("<input>", {
        type: "hidden",
        name: submitter.name,
        value: submitter.value,
      }).appendTo(this);
    }

    $submitButton.prop("disabled", true);

    var savingText = (abccAdmin.i18n && abccAdmin.i18n.saving) ? abccAdmin.i18n.saving : "Saving\u2026";
    if ($submitButton.is("input")) {
      $submitButton.val(savingText);
    } else {
      $submitButton.text(savingText);
    }

    // Reset button after 5 seconds as a fallback
    setTimeout(() => {
      $submitButton.prop("disabled", false);
      if ($submitButton.is("input")) {
        $submitButton.val(originalText);
      } else {
        $submitButton.text(originalText);
      }
    }, 5000);
  });

  // A key typed beside an edited endpoint still belongs to the saved host until the form is saved.
  var abccCustomEndpointDirty = false;

  function abccRequireCustomEndpointSave() {
    abccCustomEndpointDirty = true;
    $('.abcc-validate-key[data-provider="custom"]').prop("disabled", true);

    var $status = $('.api-validation-status[data-provider="custom"]');
    $status.removeClass("verified failed loading");
    abcc.showStatus($status, abcc.i18n("saveEndpointFirst"), "info");
  }

  $(document).on(
    "input change",
    '#abcc_custom_endpoint_base_url, input[name="abcc_custom_endpoint[allow_local]"]',
    abccRequireCustomEndpointSave
  );

  // API Key Validation — validate a single provider and update its status span.
  function abccValidateProvider(provider) {
    if (provider === "custom" && abccCustomEndpointDirty) {
      return;
    }

    const $status = $(
      '.api-validation-status[data-provider="' + provider + '"]',
    );
    if (!$status.length) {
      return;
    }

    $status.removeClass("verified failed").addClass("loading");
    abcc.showStatus($status, "", "loading");

    const $keyInput = $("#" + provider + "_api_key");
    const apiKey = $keyInput.length ? $keyInput.val().trim() : "";

    $.post(
      ajaxurl,
      {
        action: "abcc_validate_api_key",
        provider: provider,
        api_key: apiKey,
        nonce: abccAdmin.nonce,
      },
      function (response) {
        $status.removeClass("loading");
        var $badge = $('.abcc-provider-badge[data-provider="' + provider + '"][data-badge-kind="validation"]');
        if (response.success) {
          $status.addClass("verified");
          abcc.showStatus($status, "✓ " + response.data.message, "success");
          $badge
            .removeClass("abcc-provider-badge--failed abcc-provider-badge--manual abcc-provider-badge--none")
            .addClass("abcc-provider-badge--verified")
            .text("✓ " + abcc.i18n("verified"));
        } else {
          $status.addClass("failed");
          abcc.showStatus($status, "✗ " + response.data.message, "error");
          $badge
            .removeClass("abcc-provider-badge--verified abcc-provider-badge--manual abcc-provider-badge--none")
            .addClass("abcc-provider-badge--failed")
            .text("✗ " + abcc.i18n("validationFailed"));
        }
      },
    ).fail(function () {
      $status.removeClass("loading").addClass("failed");
      abcc.showStatus($status, "✗ " + abcc.i18n("connectionError"), "error");
    });
  }

  // "Remove saved key" is a destructive submit; confirm before the form posts.
  $(document).on("click", ".abcc-remove-key", function (e) {
    if (!window.confirm(abcc.i18n("confirmRemoveKey"))) {
      e.preventDefault();
    }
  });

  // Every field with data-autosave-key gets one "Saves automatically" hint so
  // users learn there is no Save button for it. Radios share one hint per key.
  (function () {
    var seen = {};
    $("[data-autosave-key]").each(function () {
      var $field = $(this);
      var key = $field.data("autosave-key");
      if (!key || seen[key]) {
        return;
      }
      seen[key] = true;
      var $host = $field.closest("td");
      if (!$host.length) {
        $host = $field.parent();
      }
      if ($host.find(".abcc-autosave-hint").length) {
        return;
      }
      $host.append(
        $("<span>").addClass("abcc-autosave-hint").text(abccAdmin.i18n.savesAutomatically || "Saves automatically")
      );
    });
  })();

  // Fallback provider: rebuild the model list when the provider changes.
  $(document).on("change", "#abcc_fallback_provider", function () {
    const $model = $("#abcc_fallback_model");
    const map = $model.data("models") || {};
    const provider = $(this).val();
    const $wrap = $model.closest(".abcc-fallback-model");

    $model.empty();
    $(".abcc-fallback-suggestion-status").text("");

    if (!provider || !map[provider]) {
      $model.prop("disabled", true);
      $wrap.hide();
      return;
    }

    $.each(map[provider], function (id, label) {
      $model.append($("<option>").val(id).text(label));
    });
    $model.prop("disabled", false);
    $wrap.show();
  });

  // Fallback suggestion: fill both selects. Nothing is active until the form is saved.
  $(document).on("click", ".abcc-fallback-use-suggestion", function () {
    const $button = $(this);
    $("#abcc_fallback_provider").val($button.attr("data-provider")).trigger("change");
    $("#abcc_fallback_model").val($button.attr("data-model"));
    $button.siblings(".abcc-fallback-suggestion-status").text(abcc.i18n("fallbackPicked"));
  });

  // Validate all providers at once (called after save).
  window.abccValidateAPIKeys = function () {
    $(".api-validation-status[data-provider]").each(function () {
      abccValidateProvider($(this).data("provider"));
    });
  };

  // Validate button — explicit click handler.
  $(document).on("click", ".abcc-validate-key", function () {
    const provider = $(this).data("provider");
    if (provider) {
      abccValidateProvider(provider);
    }
  });

  // Validate a single provider when the user finishes typing in its key field.
  $('input[id$="_api_key"]').on("blur", function () {
    if ($(this).val().trim() === "") {
      return;
    }
    // Derive provider from input id: openai_api_key → openai, etc.
    const provider = $(this).attr("id").replace("_api_key", "");
    abccValidateProvider(provider);
  });

  // Keyword Groups Dynamic UI
  $("#abcc-add-group").on("click", function (e) {
    e.preventDefault();
    const $container = $("#abcc-keyword-groups-container");
    // Removed groups leave gaps; reusing the child count would collide with
    // a surviving group's index and PHP would keep only the last one.
    let index = 0;
    $container.children().each(function () {
      const existing = parseInt($(this).attr("data-index"), 10);
      if (!isNaN(existing) && existing >= index) {
        index = existing + 1;
      }
    });

    const tpl = $("#abcc-group-template").html();
    if (!tpl) {
      return;
    }
    $container.append(tpl.replace(/__INDEX__/g, index));
    updateTemplateSelectors();
  });

  $(document).on("click", ".abcc-remove-group", function () {
    if (confirm(abcc.i18n("confirmDeleteGroup"))) {
      $(this).closest(".abcc-group-item").remove();
    }
  });

  // Content Templates Dynamic UI
  $("#abcc-add-template").on("click", function (e) {
    e.preventDefault();
    const $container = $("#abcc-templates-container");
    const slug = "custom_" + Math.random().toString(36).substr(2, 9);

    // Translated strings go in through attr/text so quotes and brackets cannot break the markup.
    const $header = $('<div class="abcc-group-header"></div>')
      .append(
        $('<input type="text" class="abcc-template-name-input" value="">').attr({
          name: "abcc_template_name[" + slug + "]",
          placeholder: abcc.i18n("newTemplateName"),
        })
      )
      .append($('<input type="hidden" name="abcc_template_slug[]">').val(slug))
      .append($('<span class="abcc-remove-item abcc-remove-template"></span>').text("× " + abcc.i18n("remove")));
    const $newTemplate = $('<div class="abcc-template-item"></div>')
      .attr("data-slug", slug)
      .append($header)
      .append($('<textarea rows="3" class="large-text"></textarea>').attr("name", "abcc_template_prompt[" + slug + "]"));

    $container.append($newTemplate);

    // Update all template selectors in keyword groups
    updateTemplateSelectors();
  });

  $(document).on("click", ".abcc-remove-template", function () {
    if (confirm(abcc.i18n("confirmDeleteTemplate"))) {
      $(this).closest(".abcc-template-item").remove();
      updateTemplateSelectors();
    }
  });

  // Function to update all template dropdowns when a template is added or removed
  function updateTemplateSelectors() {
    const options = [{ value: "default", label: abcc.i18n("defaultTemplate") }];

    $(".abcc-template-item").each(function () {
      const slug = $(this).data("slug");
      if (!slug || slug === "default") {
        return;
      }
      const $nameInput = $(this).find('input[name^="abcc_template_name["]');
      const name = $nameInput.length
        ? ($nameInput.val() || "").trim()
        : ($(this).find(".abcc-group-header strong").text() || "").trim();
      options.push({ value: slug, label: name || abcc.i18n("unnamedTemplate") });
    });

    $('select[name^="abcc_group_template"]').each(function () {
      const currentVal = $(this).val();
      $(this).empty();
      options.forEach(function (opt) {
        $(this).append($("<option>").val(opt.value).text(opt.label));
      }, this);
      // Restore previous selection if it still exists
      if ($(this).find('option[value="' + currentVal + '"]').length) {
        $(this).val(currentVal);
      }
    });
  }

  // Manual post creation from the settings page "Create post manually" button
  $("#generate-post").on("click", function () {
    var $btn = $(this);
    var $status = $("#abcc-manual-generation-status");

    $btn.prop("disabled", true);
    abcc.showStatus($status, abcc.i18n("queueing"));

    var groupIndex = $("#abcc-group-select").length
      ? $("#abcc-group-select").val()
      : null;

    $.ajax({
      url: ajaxurl,
      method: "POST",
      data: {
        action: "abcc_create_post",
        nonce: abccAdmin.buttonNonce,
        group_index: groupIndex,
        post_type: $("#abcc_selected_post_types").length
          ? ($("#abcc_selected_post_types").val() || [])[0] || "post"
          : "post",
      },
      success: function (response) {
        if (response.success) {
          abccActiveRunId = "";
          abcc.showStatus($status, response.data.message);
          refreshJobLog();
          pollJob(response.data.job_id, {
            onUpdate: function (job) {
              abcc.showStatus($status, job.progressLabel || abcc.i18n("status") + " " + job.statusLabel);
            },
            onSuccess: function (job) {
              abcc.showStatus(
                $status,
                abcc.i18n("postCreatedId").replace("%d", job.post_id),
                "success"
              );
              $btn.prop("disabled", false);
            },
            onFailed: function (message) {
              abcc.setError($status, message);
              $btn.prop("disabled", false);
            },
            onError: function (message) {
              abcc.setError($status, message);
              $btn.prop("disabled", false);
            },
          });
        } else {
          abcc.setError($status, response.data.message);
          $btn.prop("disabled", false);
        }
      },
      error: function (xhr) {
        abcc.setError($status, abcc.i18n("errorGenerating").replace("%s", xhr.statusText));
        $btn.prop("disabled", false);
      },
    });
  });

  // Live cost estimate: any length, model or source input refreshes the
  // estimate line inside the same .abcc-cost-scope. The server owns the math.
  var abccCostTimers = [];
  var abccCostRequestId = 0;

  function abccRefreshCostEstimate($scope) {
    var $target = $scope.find("[data-abcc-cost]").first();
    if (!$target.length || typeof abccAdmin === "undefined" || !abccAdmin.estimateNonce) {
      return;
    }

    var requestId = ++abccCostRequestId;
    $scope.data("abccCostRequest", requestId);

    var data = {
      action: "abcc_estimate_cost",
      nonce: abccAdmin.estimateNonce,
    };
    var $length = $scope.find("[data-abcc-cost-length]").first();
    var $model = $scope.find("[data-abcc-cost-model]").first();
    var $source = $scope.find("[data-abcc-cost-source]").first();

    if ($length.length && parseInt($length.val(), 10) > 0) {
      data.char_limit = parseInt($length.val(), 10);
    }
    if ($model.length && $model.val()) {
      data.model = $model.val();
    }
    if ($source.length && $source.val()) {
      data.source = $source.val();
    }

    $.post(ajaxurl, data).done(function (response) {
      if (!response || !response.success || $scope.data("abccCostRequest") !== requestId) {
        return;
      }
      var mode = $target.attr("data-abcc-cost");
      $target.find(".abcc-cost-estimate__summary").text(mode === "cost" ? response.data.cost : response.data.summary);
      $target.find(".abcc-cost-estimate__detail").text(response.data.detail);
    });
  }

  $(document).on("input change", "[data-abcc-cost-length], [data-abcc-cost-model], [data-abcc-cost-source]", function () {
    var $field = $(this);
    var $scope = $field.closest(".abcc-cost-scope");
    var displaySelector = $field.attr("data-abcc-words-display");

    // The word count is plain arithmetic, so it follows the slider without a round trip.
    if (displaySelector) {
      var $display = $(displaySelector);
      var template = $display.attr("data-template") || "%s";
      $display.text(template.replace("%s", Math.max(1, Math.round(parseInt($field.val(), 10) * 0.75))));
    }

    if (!$scope.length) {
      return;
    }

    $scope.data("abccCostRequest", ++abccCostRequestId);

    var index = $scope.data("abccCostTimer");
    if (typeof index === "undefined") {
      index = abccCostTimers.length;
      abccCostTimers.push(null);
      $scope.data("abccCostTimer", index);
    }
    clearTimeout(abccCostTimers[index]);
    abccCostTimers[index] = setTimeout(function () {
      abccRefreshCostEstimate($scope);
    }, 300);
  });

  // User-added models: typed IDs for native providers, catalog picks for OpenRouter.
  $(".abcc-custom-models").closest("form").each(function () {
    $(this).data("abccModelSettingsSnapshot", $(this).serialize());
  });

  function abccModelPost(action, data) {
    return $.post(ajaxurl, $.extend({ action: action, nonce: abccAdmin.modelNonce }, data));
  }

  function abccModelFeedback($box, message, isError) {
    $box
      .find(".abcc-custom-model-feedback")
      .text(message || "")
      .toggleClass("abcc-error", !!isError);
  }

  function abccModelSettingsAreSaved($box) {
    var $form = $box.closest("form");
    var snapshot = $form.data("abccModelSettingsSnapshot");

    if ($form.length && typeof snapshot === "string" && $form.serialize() !== snapshot) {
      abccModelFeedback($box, abcc.i18n("saveBeforeModelChange"), true);
      return false;
    }

    return true;
  }

  function abccAddModel($box, data) {
    if (!abccModelSettingsAreSaved($box)) {
      return;
    }

    abccModelFeedback($box, abcc.i18n("saving"), false);
    abccModelPost("abcc_add_custom_model", data)
      .done(function (response) {
        if (response && response.success) {
          window.location.reload();
          return;
        }
        abccModelFeedback($box, (response && response.data && response.data.message) || abcc.i18n("errorOccurred"), true);
      })
      .fail(function () {
        abccModelFeedback($box, abcc.i18n("networkError"), true);
      });
  }

  $(document).on("click", ".abcc-custom-model-add", function () {
    var $box = $(this).closest(".abcc-custom-models");
    var modelId = $.trim($box.find(".abcc-custom-model-id").val());

    if (!modelId) {
      abccModelFeedback($box, abcc.i18n("modelIdRequired"), true);
      return;
    }

    abccAddModel($box, {
      provider: $box.attr("data-provider"),
      model_id: modelId,
      name: $box.find(".abcc-custom-model-name").val(),
      context_window: $box.find(".abcc-custom-model-context").val(),
      max_output: $box.find(".abcc-custom-model-output").val(),
    });
  });

  $(document).on("click", ".abcc-openrouter-add", function () {
    var $box = $(this).closest(".abcc-custom-models");
    abccAddModel($box, { provider: $box.attr("data-provider"), model_id: $(this).attr("data-model-id") });
  });

  $(document).on("click", ".abcc-custom-model-remove", function () {
    var $box = $(this).closest(".abcc-custom-models");

    if (!abccModelSettingsAreSaved($box) || !window.confirm(abcc.i18n("confirmRemoveModel"))) {
      return;
    }

    abccModelPost("abcc_remove_custom_model", { provider: $box.attr("data-provider"), model_id: $(this).attr("data-model-id") })
      .done(function (response) {
        if (response && response.success) {
          window.location.reload();
          return;
        }
        abccModelFeedback($box, (response && response.data && response.data.message) || abcc.i18n("errorOccurred"), true);
      })
      .fail(function () {
        abccModelFeedback($box, abcc.i18n("networkError"), true);
      });
  });

  var abccOpenRouterSearchTimer = null;

  // Enter in these fields must not submit the surrounding settings form.
  $(document).on("keydown", ".abcc-openrouter-search, .abcc-custom-model-fields input", function (event) {
    if (event.key === "Enter") {
      event.preventDefault();
    }
  });

  $(document).on("input", ".abcc-openrouter-search", function () {
    var $input = $(this);
    var $box = $input.closest(".abcc-custom-models");
    var $results = $box.find(".abcc-openrouter-results");
    var query = $.trim($input.val());

    clearTimeout(abccOpenRouterSearchTimer);

    if (query.length < 2) {
      $results.empty();
      abccModelFeedback($box, "", false);
      return;
    }

    abccOpenRouterSearchTimer = setTimeout(function () {
      abccModelFeedback($box, abcc.i18n("searching"), false);

      abccModelPost("abcc_search_openrouter_models", { query: query })
        .done(function (response) {
          $results.empty();

          if (!response || !response.success) {
            abccModelFeedback($box, (response && response.data && response.data.message) || abcc.i18n("errorOccurred"), true);
            return;
          }
          if (response.data.message) {
            abccModelFeedback($box, response.data.message, true);
            return;
          }
          if (!response.data.results.length) {
            abccModelFeedback($box, abcc.i18n("noModelsFound"), false);
            return;
          }

          abccModelFeedback($box, "", false);
          $.each(response.data.results, function (i, result) {
            var $item = $("<li>").append($("<span>").text(result.label + " "), $("<code>").text(result.id), " ");
            if (result.listed) {
              $item.append($("<em>").text(abcc.i18n("modelAdded")));
            } else {
              $item.append(
                $("<button>")
                  .attr("type", "button")
                  .addClass("button button-small abcc-openrouter-add")
                  .attr("data-model-id", result.id)
                  .text(abcc.i18n("addModel"))
              );
            }
            $results.append($item);
          });
        })
        .fail(function () {
          abccModelFeedback($box, abcc.i18n("networkError"), true);
        });
    }, 300);
  });

  function abccComposerFieldsVisible() {
    var $fields = $("#abcc-composer-fields");
    return $fields.length > 0 && !$fields.prop("hidden") && $fields.is(":visible");
  }

  // Composer \u2014 expand / collapse the editor.
  $("#abcc-composer-toggle").on("click", function () {
    var $btn = $(this);
    var $fields = $("#abcc-composer-fields");
    var $summary = $("#abcc-composer-summary");
    var expanded = $btn.attr("aria-expanded") === "true";

    $btn.attr("aria-expanded", !expanded);
    $btn.text(expanded ? abcc.i18n("change") : abcc.i18n("collapse"));
    $fields.prop("hidden", expanded);
    $summary.toggle(expanded);
  });

  // Composer \u2014 Generate Now.
  $("#abcc-composer-generate").on("click", function () {
    var $btn = $(this);
    var $status = $("#abcc-composer-status");

    var data = {
      action: "abcc_create_post",
      nonce: abccAdmin.buttonNonce,
    };

    // Send overrides only for fields the user can see. The toggle's
    // aria-expanded can disagree with the DOM, so check the DOM.
    if (abccComposerFieldsVisible()) {
      data.source = $("#abcc-composer-source").val();
      data.model = $("#abcc-composer-model").val();
      data.post_status = $("input[name='abcc-composer-status']:checked").val();
      data.source_notes = $("#abcc-composer-notes").val() || "";
    }

    $btn.prop("disabled", true);
    abcc.showStatus($status, abcc.i18n("queueing"));

    $.ajax({
      url: ajaxurl,
      method: "POST",
      data: data,
      success: function (response) {
        if (response.success) {
          abcc.showStatus($status, response.data.message);
          pollJob(response.data.job_id, {
            onUpdate: function (job) {
              abcc.showStatus($status, job.progressLabel || abcc.i18n("status") + " " + job.statusLabel);
            },
            onSuccess: function (job) {
              const $link = $("<a>")
                .attr("href", abccAdmin.adminUrl + "post=" + encodeURIComponent(job.post_id) + "&action=edit")
                .text(abccAdmin.i18n.editPost || "Edit post");
              const $msg = $("<span>").text(abccAdmin.i18n.postCreated || "Post created!").append(" ", $link);

              abcc.showHtml($status, $msg, "success");
              $btn.prop("disabled", false);
            },
            onFailed: function (message) {
              abcc.setError($status, message);
              $btn.prop("disabled", false);
            },
            onError: function (message) {
              abcc.setError($status, message);
              $btn.prop("disabled", false);
            },
          });
        } else {
          abcc.setError($status, response.data.message);
          $btn.prop("disabled", false);
        }
      },
      error: function (xhr) {
        abcc.setError($status, abcc.i18n("errorPrefix").replace("%s", xhr.statusText));
        $btn.prop("disabled", false);
      },
    });
  });

  // Bulk Generate Panel Toggle
  $(".abcc-panel-header").on("click", function () {
    const $panel = $(this).closest(".abcc-collapsible-panel");
    const $content = $panel.find(".abcc-panel-content");
    const $icon = $(this).find(".dashicons");

    $content.slideToggle(200);
    if ($icon.hasClass("dashicons-arrow-down-alt2")) {
      $icon.removeClass("dashicons-arrow-down-alt2").addClass("dashicons-arrow-up-alt2");
    } else {
      $icon.removeClass("dashicons-arrow-up-alt2").addClass("dashicons-arrow-down-alt2");
    }
  });

  // Regenerate Post Logic
  $(document).on("click", ".abcc-regenerate-post", function (e) {
    e.preventDefault();
    const $link = $(this);
    const postId = $link.data("post-id");
    const $statusCell = $link.closest("td");

    if (!confirm(abcc.i18n("confirmRegeneratePost"))) {
      return;
    }

    $link.css("pointer-events", "none");
    abcc.showStatus($statusCell, abcc.i18n("regenerating"));

    $.post(
      ajaxurl,
      {
        action: "abcc_regenerate_post",
        post_id: postId,
        nonce: abccAdmin.nonce,
      },
      function (response) {
        if (response.success) {
          abccActiveRunId = "";
          abcc.showStatus($statusCell, response.data.message);
          refreshJobLog();
          pollJob(response.data.job_id, {
            onUpdate: function (job) {
              abcc.showStatus($statusCell, job.progressLabel || abcc.i18n("status") + " " + job.statusLabel);
            },
            onSuccess: function (job) {
              abcc.showStatus($statusCell, abcc.i18n("doneRedirecting"), "success");
              window.location.href = job.edit_url;
            },
            onFailed: function (message) {
              abcc.setError($statusCell, message);
              $link.css("pointer-events", "auto");
            },
            onError: function (message) {
              abcc.setError($statusCell, message);
              $link.css("pointer-events", "auto");
            },
          });
        } else {
          abcc.setError(
            $statusCell,
            response.data.message || abcc.i18n("errorOccurred"),
          );
          $link.css("pointer-events", "auto");
        }
      },
    ).fail(function () {
      abcc.setError($statusCell, abcc.i18n("networkError"));
      $link.css("pointer-events", "auto");
    });
  });

  // ── Bulk Generate ─────────────────────────────────────────────────────────
  var $bulkKeywords = $('#abcc-bulk-keywords-input');
  var $bulkStart    = $('#abcc-bulk-start');

  if ($bulkStart.length) {
    function updateBulkCount() {
      var keywords = $bulkKeywords.val().split('\n').map(function (s) { return s.trim(); }).filter(Boolean);
      var count = keywords.length;
      $bulkStart.prop('disabled', count === 0);
      var label = count === 1
        ? (abccAdmin.i18n.generateOnePost || 'Generate 1 Post')
        : (abccAdmin.i18n.generateNPosts || 'Generate %d Posts').replace('%d', count);
      $bulkStart.text(label);
    }

    $bulkKeywords.on('input', updateBulkCount);

    $('#abcc-bulk-file-upload').on('change', function () {
      var file = this.files[0];
      if (!file) { return; }
      var reader = new FileReader();
      reader.onload = function (e) {
        $bulkKeywords.val(e.target.result.trim());
        updateBulkCount();
      };
      reader.readAsText(file);
    });

    $bulkStart.on('click', function () {
      var seen     = {};
      var keywords = $bulkKeywords.val().split('\n').map(function (s) { return s.trim(); }).filter(function (kw) {
        var key = kw.toLowerCase();
        if (!kw || seen[key]) { return false; }
        seen[key] = true;
        return true;
      });
      if (!keywords.length) { return; }
      $bulkKeywords.val(keywords.join('\n'));
      updateBulkCount();

      // Codes that mean every remaining keyword would fail the same way.
      var STOP_CODES = ['abcc_provider_auth_error', 'abcc_no_api_key', 'abcc_ai_disabled', 'abcc_unknown_provider', 'wpai_connector_not_approved'];
      var stopped    = false;

      function lockForm(locked) {
        $bulkStart.prop('disabled', locked);
        $bulkKeywords.prop('disabled', locked);
        $('#abcc-bulk-file-upload, #abcc-bulk-template, #abcc-bulk-model, #abcc-bulk-draft').prop('disabled', locked);
      }
      function leaveWarning(e) {
        e.preventDefault();
        e.returnValue = abccAdmin.i18n.bulkLeaveWarning || '';
        return e.returnValue;
      }

      var $progress = $('#abcc-bulk-progress');
      var $body     = $('#abcc-bulk-log-body');
      var created    = 0;
      var failed     = 0;
      var remaining  = [];
      var unanswered = 0;
      $progress.show();
      $body.empty();
      $progress.find('.abcc-bulk-summary').remove();
      lockForm(true);
      window.addEventListener('beforeunload', leaveWarning);

      var template = $('#abcc-bulk-template').val();
      var model    = $('#abcc-bulk-model').val();
      var draft    = $('#abcc-bulk-draft').is(':checked') ? '1' : '0';

      // Hold each row by reference: re-querying by a keyword attribute
      // selector breaks on keywords containing quotes and picks the wrong
      // row when two entries share a keyword.
      var bulkRows = keywords.map(function (kw) {
        var $tr = $(
          '<tr>' +
          '<td>' + abccEscapeHtml(kw) + '</td>' +
          '<td class="abcc-bulk-status">' + abccEscapeHtml(abccAdmin.i18n.queued || 'Queued') + '</td>' +
          '<td class="abcc-bulk-result"></td>' +
          '</tr>'
        );
        $body.append($tr);
        return $tr;
      });

      function processNext(index) {
        if (index >= keywords.length) {
          lockForm(false);
          window.removeEventListener('beforeunload', leaveWarning);
          $('#abcc-bulk-file-upload').val('');

          // Created keywords leave the box so a second click cannot repeat them;
          // failed and skipped ones stay for a retry.
          $bulkKeywords.val(remaining.join('\n'));
          updateBulkCount();

          var summary = (abccAdmin.i18n.bulkSummary || 'Done: %1$s created, %2$s failed')
            .replace('%1$s', created)
            .replace('%2$s', failed);
          if (stopped) {
            summary += ' ' + (abccAdmin.i18n.bulkStopped || 'Stopped after a configuration error.');
          } else if (unanswered) {
            // The server may have finished a post whose answer never arrived.
            summary += ' ' + (abccAdmin.i18n.bulkCheckLogHint || 'Some requests got no answer. Check the Generation Log before running those keywords again.');
          } else if (remaining.length) {
            summary += ' ' + (abccAdmin.i18n.bulkRetryHint || 'The keywords that failed are still in the box, so you can try them again.');
          }
          var $summary = $('<p class="abcc-bulk-summary">').text(summary);
          if (abccAdmin.logUrl) {
            $summary.append(' \u2014 ', $('<a>').attr('href', abccAdmin.logUrl).text(abccAdmin.i18n.viewLog || 'View log \u2192'));
          }
          $progress.append($summary);
          return;
        }
        var kw  = keywords[index];
        var $tr = bulkRows[index];
        if (stopped) {
          remaining.push(kw);
          $tr.find('.abcc-bulk-status').text(abccAdmin.i18n.skipped || 'Skipped');
          processNext(index + 1);
          return;
        }
        $tr.find('.abcc-bulk-status').text(abccAdmin.i18n.generating || 'Generating\u2026');

        $.post(ajaxurl, {
          action:   'abcc_bulk_generate_single',
          nonce:    abccAdmin.nonce,
          keyword:  kw,
          template: template,
          model:    model,
          draft:    draft
        }).done(function (response) {
          if (response.success) {
            created++;
            $tr.find('.abcc-bulk-status').text(abccAdmin.i18n.done || 'Done');
            if (response.data && response.data.edit_url) {
              $tr.find('.abcc-bulk-result').html(
                '<a href="' + abccEscapeHtml(response.data.edit_url) + '">' +
                abccEscapeHtml(abccAdmin.i18n.editPost || 'Edit post') + '</a>'
              );
            }
            if (response.data && response.data.image_failed) {
              $tr.find('.abcc-bulk-result').append(' ', $('<span class="description">').text(abccAdmin.i18n.noImage || '(no image)'));
            }
          } else {
            failed++;
            remaining.push(kw);
            var msg = response.data && response.data.message ? response.data.message : abccAdmin.i18n.error;
            $tr.find('.abcc-bulk-status').text(abccAdmin.i18n.failed || 'Failed');
            $tr.find('.abcc-bulk-result').text(msg);
            if (response.data && STOP_CODES.indexOf(response.data.code) !== -1) {
              stopped = true;
            }
          }
        }).fail(function () {
          failed++;
          unanswered++;
          remaining.push(kw);
          $tr.find('.abcc-bulk-status').text(abccAdmin.i18n.failed || 'Failed');
          $tr.find('.abcc-bulk-result').text(abcc.i18n("networkError"));
        }).always(function () {
          processNext(index + 1);
        });
      }

      processNext(0);
    });
  }
  // ── End Bulk Generate ─────────────────────────────────────────────────────

  // ── Image provider options toggle ─────────────────────────────────────────
  $('input[name="preferred_image_service"]').on('change', function () {
    var selected = $(this).val();
    $('.abcc-image-provider-options').hide();
    if ('auto' === selected || 'openai' === selected) {
      $('#abcc-provider-options-openai').show();
    } else if ('gemini' === selected) {
      $('#abcc-provider-options-gemini').show();
    } else if ('stability' === selected) {
      $('#abcc-provider-options-stability').show();
    }
  });
  // ── End image provider toggle ──────────────────────────────────────────────

  // ── Dashboard: Recent Activity filter ────────────────────────────────────
  $(document).on('click', '.abcc-filter-btn', function () {
    var $btn   = $(this);
    var filter = $btn.data('filter');
    var $list  = $('#abcc-dash-activity-list');
    var $items = $list.find('.abcc-activity-item');
    var $empty = $list.siblings('.abcc-activity-empty');

    $btn.closest('.abcc-activity-filters').find('.abcc-filter-btn').removeClass('abcc-filter-btn--active').attr('aria-pressed', 'false');
    $btn.addClass('abcc-filter-btn--active').attr('aria-pressed', 'true');

    var visible = 0;
    $items.each(function () {
      var show = ('all' === filter) || ($(this).data('status') === filter);
      $(this).toggle(show);
      if (show) { visible++; }
    });
    $empty.toggle(visible === 0);
  });
  // ── End Dashboard filter ──────────────────────────────────────────────────
});
