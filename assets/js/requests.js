/**
 * RePlate Collection Requests, Tracking Handover/Collection & Complaints
 */

(function ($) {
  $(function () {
    // Collection Request Submission Form
    $('#collectionRequestForm').on('submit', function (e) {
      e.preventDefault();
      const $form = $(this);
      const $fb = $('#requestFeedback');
      RePlate.clearFieldErrors($form);
      $fb.hide();

      const maxQty = parseFloat($('#maxAvailableQty').val());
      const expiryIso = $('#donationExpiryIso').val();
      const qty = parseFloat($('#reqQuantity').val());
      const orgName = $('#reqOrgName').val().trim();
      const contact = $('#reqContact').val().trim();
      const pickupStr = $('#reqPickupDt').val();

      let valid = true;
      if (isNaN(qty) || qty <= 0) {
        RePlate.setFieldError($('#reqQuantity'), 'Enter a valid quantity greater than zero.');
        valid = false;
      } else if (qty > maxQty) {
        RePlate.setFieldError($('#reqQuantity'), `Requested quantity cannot exceed available ${maxQty}.`);
        valid = false;
      }

      if (orgName.length < 2) {
        RePlate.setFieldError($('#reqOrgName'), 'Organisation or recipient name is required.');
        valid = false;
      }
      if (!RePlate.isValidPhone(contact)) {
        RePlate.setFieldError($('#reqContact'), 'Enter a valid contact number.');
        valid = false;
      }
      if (!pickupStr) {
        RePlate.setFieldError($('#reqPickupDt'), 'Preferred pickup date and time is required.');
        valid = false;
      } else {
        const pickupDt = new Date(pickupStr);
        if (pickupDt <= new Date()) {
          RePlate.setFieldError($('#reqPickupDt'), 'Pickup time must be in the future.');
          valid = false;
        } else if (expiryIso && pickupDt > new Date(expiryIso)) {
          RePlate.setFieldError($('#reqPickupDt'), 'Pickup time must be before the food expiry time.');
          valid = false;
        }
      }

      if (!valid) {
        RePlate.showFeedback($fb, 'Please correct the highlighted fields.', false);
        return;
      }

      const $btn = $('#submitRequestBtn').prop('disabled', true).text('Submitting...');
      $.post($form.attr('action'), $form.serialize())
        .done(function (res) {
          if (res.success) {
            RePlate.showFeedback($fb, res.message, true);
            RePlate.showToast(res.message, 'success');
            setTimeout(function () {
              window.location.href = res.redirect || RePlate.buildUrl('requests.php');
            }, 900);
          } else {
            RePlate.showFeedback($fb, res.message || 'Unable to submit request.', false);
            $btn.prop('disabled', false).text('Submit Collection Request');
          }
        })
        .fail(function (xhr) {
          RePlate.showFeedback($fb, xhr.responseJSON?.message || 'Error submitting request.', false);
          $btn.prop('disabled', false).text('Submit Collection Request');
        });
    });

    // Donor Approve Request
    $(document).on('click', '.js-approve-req', function () {
      const id = $(this).data('id');
      const ref = $(this).data('ref');
      RePlate.confirmDialog(
        'Approve Collection Request',
        `Approve request ${ref}? Available food quantity will be deducted immediately and a tracking record will be created.`,
        function () {
          $.post(RePlate.buildUrl('api/requests_api.php'), {
            action: 'approve',
            request_id: id,
            csrf_token: RePlate.csrfToken
          }).done(function (res) {
            if (res.success) {
              RePlate.showToast(res.message, 'success');
              setTimeout(function () { window.location.reload(); }, 700);
            } else {
              RePlate.showToast(res.message || 'Could not approve request.', 'error');
            }
          }).fail(function (xhr) {
            RePlate.showToast(xhr.responseJSON?.message || 'Error approving request.', 'error');
          });
        }
      );
    });

    // Donor Reject Request
    $(document).on('click', '.js-reject-req', function () {
      const id = $(this).data('id');
      const ref = $(this).data('ref');
      RePlate.confirmDialog(
        'Reject Collection Request',
        `Decline collection request ${ref}?`,
        function () {
          $.post(RePlate.buildUrl('api/requests_api.php'), {
            action: 'reject',
            request_id: id,
            csrf_token: RePlate.csrfToken
          }).done(function (res) {
            if (res.success) {
              RePlate.showToast(res.message, 'success');
              setTimeout(function () { window.location.reload(); }, 700);
            } else {
              RePlate.showToast(res.message || 'Could not reject request.', 'error');
            }
          }).fail(function (xhr) {
            RePlate.showToast(xhr.responseJSON?.message || 'Error rejecting request.', 'error');
          });
        }
      );
    });

    // Recipient Cancel Request
    $(document).on('click', '.js-cancel-req', function () {
      const id = $(this).data('id');
      const ref = $(this).data('ref');
      RePlate.confirmDialog(
        'Cancel Collection Request',
        `Are you sure you want to cancel request ${ref}? Reserved food quantities (if approved) will be returned to available inventory.`,
        function () {
          $.post(RePlate.buildUrl('api/requests_api.php'), {
            action: 'cancel',
            request_id: id,
            csrf_token: RePlate.csrfToken
          }).done(function (res) {
            if (res.success) {
              RePlate.showToast(res.message, 'success');
              setTimeout(function () { window.location.reload(); }, 700);
            } else {
              RePlate.showToast(res.message || 'Could not cancel request.', 'error');
            }
          }).fail(function (xhr) {
            RePlate.showToast(xhr.responseJSON?.message || 'Error cancelling request.', 'error');
          });
        }
      );
    });

    // Donor Confirm Handover
    $(document).on('click', '.js-confirm-handover', function () {
      const id = $(this).data('id');
      const code = $(this).data('code');
      RePlate.confirmDialog(
        'Confirm Food Handover',
        `Confirm that the surplus food for ${code} has been handed over to the recipient/NGO?`,
        function () {
          $.post(RePlate.buildUrl('api/tracking_api.php'), {
            action: 'confirm_handover',
            transaction_id: id,
            csrf_token: RePlate.csrfToken
          }).done(function (res) {
            if (res.success) {
              RePlate.showToast(res.message, 'success');
              setTimeout(function () { window.location.reload(); }, 700);
            }
          }).fail(function (xhr) {
            RePlate.showToast(xhr.responseJSON?.message || 'Unable to confirm handover.', 'error');
          });
        }
      );
    });

    // Recipient Confirm Collection
    $(document).on('click', '.js-confirm-collection', function () {
      const id = $(this).data('id');
      const code = $(this).data('code');
      RePlate.confirmDialog(
        'Confirm Food Collection',
        `Confirm that you have collected the food for ${code} in good condition?`,
        function () {
          $.post(RePlate.buildUrl('api/tracking_api.php'), {
            action: 'confirm_collection',
            transaction_id: id,
            csrf_token: RePlate.csrfToken
          }).done(function (res) {
            if (res.success) {
              RePlate.showToast(res.message, 'success');
              setTimeout(function () { window.location.reload(); }, 700);
            }
          }).fail(function (xhr) {
            RePlate.showToast(xhr.responseJSON?.message || 'Unable to confirm collection.', 'error');
          });
        }
      );
    });

    // Complaint / Issue Submission
    $('#complaintForm').on('submit', function (e) {
      e.preventDefault();
      const $form = $(this);
      const $fb = $('#complaintFeedback');
      $fb.hide();

      const subject = $('#cmpSubject').val().trim();
      const desc = $('#cmpDescription').val().trim();
      if (subject.length < 4 || desc.length < 10) {
        RePlate.showFeedback($fb, 'Please enter a valid subject and description (at least 10 characters).', false);
        return;
      }

      $.post($form.attr('action'), $form.serialize())
        .done(function (res) {
          if (res.success) {
            RePlate.showFeedback($fb, res.message, true);
            RePlate.showToast(res.message, 'success');
            setTimeout(function () { window.location.reload(); }, 900);
          } else {
            RePlate.showFeedback($fb, res.message || 'Could not submit issue.', false);
          }
        })
        .fail(function (xhr) {
          RePlate.showFeedback($fb, xhr.responseJSON?.message || 'Error submitting complaint.', false);
        });
    });
  });
})(jQuery);
