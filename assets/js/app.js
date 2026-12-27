/**
 * RePlate Global jQuery Helpers, Navigation, Toasts & Confirm Dialog
 */

window.RePlate = (function ($) {
  const baseUrl = ($('meta[name="base-url"]').attr('content') || '').replace(/\/$/, '');
  const csrfToken = $('meta[name="csrf-token"]').attr('content') || '';

  function buildUrl(path) {
    if (!path) return baseUrl || '/';
    if (/^https?:\/\//i.test(path)) return path;
    return baseUrl + '/' + path.replace(/^\/+/, '');
  }

  function showToast(message, type = 'success') {
    const $toast = $('<div>')
      .addClass('toast toast-' + type)
      .text(message);
    $('#toastContainer').append($toast);
    setTimeout(function () {
      $toast.fadeOut(250, function () { $(this).remove(); });
    }, 4200);
  }

  function showFeedback($el, message, isSuccess) {
    $el.removeClass('is-success is-error')
      .addClass(isSuccess ? 'is-success' : 'is-error')
      .text(message)
      .prop('hidden', false)
      .show();
  }

  function clearFieldErrors($form) {
    $form.find('.is-invalid').removeClass('is-invalid');
    $form.find('.field-error').text('');
  }

  function setFieldError($input, message) {
    $input.addClass('is-invalid');
    $input.closest('.form-group').find('.field-error').text(message);
  }

  function isValidEmail(email) {
    return /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(String(email).trim());
  }

  function isValidPhone(phone) {
    const digits = String(phone).replace(/[\s\-\+\(\)]/g, '');
    return /^[0-9]{7,15}$/.test(digits);
  }

  function confirmDialog(title, message, onConfirm) {
    const $modal = $('#confirmModal');
    $('#confirmModalTitle').text(title || 'Confirm Action');
    $('#confirmModalMessage').text(message || 'Are you sure?');
    $modal.prop('hidden', false);

    function close() {
      $modal.prop('hidden', true);
      $('#confirmModalOk').off('click');
      $('#confirmModalCancel, #confirmModalClose').off('click');
    }

    $('#confirmModalOk').off('click').on('click', function () {
      close();
      if (typeof onConfirm === 'function') {
        onConfirm();
      }
    });
    $('#confirmModalCancel, #confirmModalClose').off('click').on('click', close);
  }

  $(function () {
    // Mobile nav toggle
    $('#navToggle').on('click', function () {
      const $nav = $('#mainNav');
      const expanded = $(this).attr('aria-expanded') === 'true';
      $(this).attr('aria-expanded', String(!expanded));
      $nav.toggleClass('open');
    });

    // Alert dismiss
    $(document).on('click', '.alert-close', function () {
      $(this).closest('.alert').fadeOut(200, function () { $(this).remove(); });
    });

    // Mark notifications as read
    $(document).on('click', '#markNotificationsBtn', function () {
      const $btn = $(this);
      $btn.prop('disabled', true);
      $.post(buildUrl('api/profile_api.php'), {
        action: 'mark_notifications_read',
        csrf_token: csrfToken
      }).done(function (res) {
        if (res.success) {
          $('.notification-item.unread').removeClass('unread');
          $('.nav-badge').remove();
          $btn.remove();
          showToast(res.message, 'success');
        }
      }).fail(function () {
        showToast('Could not mark notifications as read.', 'error');
        $btn.prop('disabled', false);
      });
    });
  });

  return {
    baseUrl,
    csrfToken,
    buildUrl,
    showToast,
    showFeedback,
    clearFieldErrors,
    setFieldError,
    isValidEmail,
    isValidPhone,
    confirmDialog
  };
})(jQuery);
