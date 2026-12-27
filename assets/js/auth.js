/**
 * RePlate Authentication & Profile Form Validation + AJAX
 */

(function ($) {
  $(function () {
    // Demo account quick-fill on login page
    $('.demo-account-btn').on('click', function () {
      $('#loginEmail').val($(this).data('email'));
      $('#loginPassword').val('RePlate@123');
      RePlate.showToast('Demo credentials filled. Click Sign In.', 'info');
    });

    // Login Form
    $('#loginForm').on('submit', function (e) {
      e.preventDefault();
      const $form = $(this);
      const $fb = $('#loginFeedback');
      RePlate.clearFieldErrors($form);
      $fb.hide();

      const email = $('#loginEmail').val().trim();
      const password = $('#loginPassword').val();
      let valid = true;

      if (!RePlate.isValidEmail(email)) {
        RePlate.setFieldError($('#loginEmail'), 'Please enter a valid email address.');
        valid = false;
      }
      if (!password) {
        RePlate.setFieldError($('#loginPassword'), 'Password is required.');
        valid = false;
      }
      if (!valid) return;

      const $btn = $('#loginSubmitBtn').prop('disabled', true).text('Signing in...');
      $.post($form.attr('action'), $form.serialize())
        .done(function (res) {
          if (res.success) {
            RePlate.showFeedback($fb, res.message, true);
            window.location.href = res.redirect || RePlate.buildUrl('index.php');
          } else {
            RePlate.showFeedback($fb, res.message || 'Login failed.', false);
            $btn.prop('disabled', false).text('Sign In');
          }
        })
        .fail(function (xhr) {
          const msg = xhr.responseJSON?.message || 'Invalid email or password.';
          RePlate.showFeedback($fb, msg, false);
          $btn.prop('disabled', false).text('Sign In');
        });
    });

    // Registration conditional fields toggle
    function syncRoleSections() {
      const role = $('#userType').val();
      const $donorBox = $('#donorSection');
      const $ngoBox = $('#ngoSection');

      if (role === 'donor') {
        $donorBox.show().find(':input').prop('disabled', false);
        $ngoBox.hide().find(':input').prop('disabled', true);
      } else if (role === 'ngo') {
        $donorBox.hide().find(':input').prop('disabled', true);
        $ngoBox.show().find(':input').prop('disabled', false);
      } else {
        $donorBox.hide().find(':input').prop('disabled', true);
        $ngoBox.hide().find(':input').prop('disabled', true);
      }
    }

    if ($('#userType').length) {
      syncRoleSections();
      $('#userType').on('change', syncRoleSections);
    }

    // Registration Form Submit
    $('#registerForm').on('submit', function (e) {
      e.preventDefault();
      const $form = $(this);
      const $fb = $('#registerFeedback');
      RePlate.clearFieldErrors($form);
      $fb.hide();

      const role = $('#userType').val();
      const fullName = $('#fullName').val().trim();
      const email = $('#regEmail').val().trim();
      const phone = $('#regPhone').val().trim();
      const city = $('#regCity').val().trim();
      const address = $('#regAddress').val().trim();
      const password = $('#regPassword').val();
      const confirmPass = $('#regConfirmPassword').val();
      let valid = true;

      if (fullName.length < 2) {
        RePlate.setFieldError($('#fullName'), 'Please enter your name or organisation name.');
        valid = false;
      }
      if (!RePlate.isValidEmail(email)) {
        RePlate.setFieldError($('#regEmail'), 'Please enter a valid email address.');
        valid = false;
      }
      if (!RePlate.isValidPhone(phone)) {
        RePlate.setFieldError($('#regPhone'), 'Enter a valid 7-15 digit mobile number.');
        valid = false;
      }
      if (city.length < 2) {
        RePlate.setFieldError($('#regCity'), 'City is required.');
        valid = false;
      }
      if (address.length < 5) {
        RePlate.setFieldError($('#regAddress'), 'Please enter a complete street address.');
        valid = false;
      }

      if (role === 'ngo') {
        if ($('#ngoOrgName').val().trim().length < 2) {
          RePlate.setFieldError($('#ngoOrgName'), 'NGO / Organisation name is required.');
          valid = false;
        }
        if ($('#ngoRegNumber').val().trim().length < 2) {
          RePlate.setFieldError($('#ngoRegNumber'), 'Registration number is required for NGOs.');
          valid = false;
        }
        if (!$('#verificationDoc')[0].files.length) {
          RePlate.setFieldError($('#verificationDoc'), 'Please upload a verification document.');
          valid = false;
        }
      }

      if (password.length < 8) {
        RePlate.setFieldError($('#regPassword'), 'Password must be at least 8 characters.');
        valid = false;
      }
      if (password !== confirmPass) {
        RePlate.setFieldError($('#regConfirmPassword'), 'Passwords do not match.');
        valid = false;
      }

      if (!valid) {
        RePlate.showFeedback($fb, 'Please correct the highlighted errors before submitting.', false);
        return;
      }

      const formData = new FormData(this);
      const $btn = $('#registerSubmitBtn').prop('disabled', true).text('Creating Account...');

      $.ajax({
        url: $form.attr('action'),
        type: 'POST',
        data: formData,
        processData: false,
        contentType: false
      }).done(function (res) {
        if (res.success) {
          RePlate.showFeedback($fb, res.message, true);
          RePlate.showToast(res.message, 'success');
          setTimeout(function () {
            window.location.href = res.redirect || RePlate.buildUrl('index.php');
          }, 900);
        } else {
          RePlate.showFeedback($fb, res.message || 'Registration failed.', false);
          $btn.prop('disabled', false).text('Create Account');
        }
      }).fail(function (xhr) {
        const msg = xhr.responseJSON?.message || 'Registration error occurred.';
        RePlate.showFeedback($fb, msg, false);
        $btn.prop('disabled', false).text('Create Account');
      });
    });

    // Update Profile Form
    $('#profileForm').on('submit', function (e) {
      e.preventDefault();
      const $form = $(this);
      const $fb = $('#profileFeedback');
      RePlate.clearFieldErrors($form);
      $fb.hide();

      const fullName = $('#profFullName').val().trim();
      const phone = $('#profPhone').val().trim();
      const address = $('#profAddress').val().trim();
      let valid = true;

      if (fullName.length < 2) {
        RePlate.setFieldError($('#profFullName'), 'Full name is required.');
        valid = false;
      }
      if (!RePlate.isValidPhone(phone)) {
        RePlate.setFieldError($('#profPhone'), 'Enter a valid mobile number.');
        valid = false;
      }
      if (address.length < 5) {
        RePlate.setFieldError($('#profAddress'), 'Complete address is required.');
        valid = false;
      }
      if (!valid) return;

      const $btn = $('#saveProfileBtn').prop('disabled', true).text('Saving...');
      $.post($form.attr('action'), $form.serialize())
        .done(function (res) {
          RePlate.showFeedback($fb, res.message, !!res.success);
          if (res.success) RePlate.showToast(res.message, 'success');
        })
        .fail(function (xhr) {
          RePlate.showFeedback($fb, xhr.responseJSON?.message || 'Failed to update profile.', false);
        })
        .always(function () {
          $btn.prop('disabled', false).text('Update Profile');
        });
    });

    // Change Password Form
    $('#passwordForm').on('submit', function (e) {
      e.preventDefault();
      const $form = $(this);
      const $fb = $('#passwordFeedback');
      $fb.hide();

      const newPass = $('#newPass').val();
      const confPass = $('#confNewPass').val();
      if (newPass.length < 8) {
        RePlate.showFeedback($fb, 'New password must be at least 8 characters.', false);
        return;
      }
      if (newPass !== confPass) {
        RePlate.showFeedback($fb, 'New passwords do not match.', false);
        return;
      }

      $.post($form.attr('action'), $form.serialize())
        .done(function (res) {
          RePlate.showFeedback($fb, res.message, !!res.success);
          if (res.success) {
            $form[0].reset();
            RePlate.showToast(res.message, 'success');
          }
        })
        .fail(function (xhr) {
          RePlate.showFeedback($fb, xhr.responseJSON?.message || 'Could not update password.', false);
        });
    });
  });
})(jQuery);
