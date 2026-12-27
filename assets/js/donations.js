/**
 * RePlate Food Donations: Form Validation, Image Preview, Live Search/Filter & Delete
 */

(function ($) {
  function escHtml(str) {
    return $('<div>').text(str == null ? '' : String(str)).html();
  }

  $(function () {
    // Food Image Preview
    $('#foodImage').on('change', function () {
      const file = this.files && this.files[0];
      if (!file) return;
      const reader = new FileReader();
      reader.onload = function (ev) {
        $('#imagePreview').attr('src', ev.target.result);
        $('#imagePreviewWrap').prop('hidden', false).show();
      };
      reader.readAsDataURL(file);
    });

    // Add / Edit Food Donation Form
    $('#donationForm').on('submit', function (e) {
      e.preventDefault();
      const $form = $(this);
      const $fb = $('#donationFormFeedback');
      RePlate.clearFieldErrors($form);
      $fb.hide();

      const foodName = $('#foodName').val().trim();
      const category = $('#foodCategory').val();
      const desc = $('#foodDescription').val().trim();
      const qty = parseFloat($('#totalQuantity').val());
      const prepStr = $('#prepDatetime').val();
      const expStr = $('#expiryDatetime').val();
      const storage = $('#storageConditions').val().trim();
      const contact = $('#donorContact').val().trim();
      const city = $('#pickupCity').val().trim();
      const address = $('#pickupAddress').val().trim();

      let valid = true;
      if (foodName.length < 2) {
        RePlate.setFieldError($('#foodName'), 'Food item name is required.');
        valid = false;
      }
      if (!category) {
        RePlate.setFieldError($('#foodCategory'), 'Please select a food category.');
        valid = false;
      }
      if (desc.length < 5) {
        RePlate.setFieldError($('#foodDescription'), 'Please describe the food item.');
        valid = false;
      }
      if (isNaN(qty) || qty <= 0) {
        RePlate.setFieldError($('#totalQuantity'), 'Quantity must be greater than zero.');
        valid = false;
      }
      if (!prepStr) {
        RePlate.setFieldError($('#prepDatetime'), 'Preparation date and time are required.');
        valid = false;
      }
      if (!expStr) {
        RePlate.setFieldError($('#expiryDatetime'), 'Expiry date and time are required.');
        valid = false;
      } else if (prepStr && new Date(expStr) <= new Date(prepStr)) {
        RePlate.setFieldError($('#expiryDatetime'), 'Expiry date/time must be later than preparation date/time.');
        valid = false;
      } else if (new Date(expStr) <= new Date()) {
        RePlate.setFieldError($('#expiryDatetime'), 'Expiry date/time must be in the future.');
        valid = false;
      }

      if (storage.length < 3) {
        RePlate.setFieldError($('#storageConditions'), 'Storage conditions are required.');
        valid = false;
      }
      if (!RePlate.isValidPhone(contact)) {
        RePlate.setFieldError($('#donorContact'), 'Please enter a valid contact number.');
        valid = false;
      }
      if (city.length < 2) {
        RePlate.setFieldError($('#pickupCity'), 'City is required.');
        valid = false;
      }
      if (address.length < 5) {
        RePlate.setFieldError($('#pickupAddress'), 'Complete pickup address is required.');
        valid = false;
      }

      if (!valid) {
        RePlate.showFeedback($fb, 'Please fix the highlighted validation errors.', false);
        return;
      }

      const formData = new FormData(this);
      const $btn = $('#submitDonationBtn').prop('disabled', true);
      const origText = $btn.text();
      $btn.text('Saving...');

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
            window.location.href = res.redirect || RePlate.buildUrl('my_donations.php');
          }, 800);
        } else {
          RePlate.showFeedback($fb, res.message || 'Unable to save donation.', false);
          $btn.prop('disabled', false).text(origText);
        }
      }).fail(function (xhr) {
        RePlate.showFeedback($fb, xhr.responseJSON?.message || 'Error saving donation.', false);
        $btn.prop('disabled', false).text(origText);
      });
    });

    // Delete Donation Listing with Confirmation Modal
    $(document).on('click', '.js-delete-donation', function () {
      const id = $(this).data('id');
      const name = $(this).data('name');
      RePlate.confirmDialog(
        'Remove Food Donation',
        `Are you sure you want to remove "${name}"? Any pending requests on this listing will be closed.`,
        function () {
          $.post(RePlate.buildUrl('api/donations_api.php'), {
            action: 'delete',
            donation_id: id,
            csrf_token: RePlate.csrfToken
          }).done(function (res) {
            if (res.success) {
              RePlate.showToast(res.message, 'success');
              $(`tr[data-donation-row="${id}"]`).fadeOut(250, function () { $(this).remove(); });
            } else {
              RePlate.showToast(res.message || 'Could not remove listing.', 'error');
            }
          }).fail(function (xhr) {
            RePlate.showToast(xhr.responseJSON?.message || 'Error removing listing.', 'error');
          });
        }
      );
    });

    // Available Donations Page: Dynamic AJAX Filter + Cards/Table Switcher
    if ($('#donationFilterForm').length) {
      let currentView = 'cards';
      let fetchTimer = null;

      function renderDonations(items) {
        const $cards = $('#donationsCardsContainer').empty();
        const $tbody = $('#donationsTableBody').empty();
        $('#donationResultCount').text(`Showing ${items.length} food donation${items.length === 1 ? '' : 's'}`);

        if (!items.length) {
          $cards.html('<div class="panel empty-state" style="grid-column:1/-1;"><h3>No Matching Donations Found</h3><p>Try clearing some filters or widening the expiry window.</p><button type="button" class="btn btn-primary btn-sm js-reset-filters-inline">Reset Filters &amp; Show Active Donations</button></div>');
          $tbody.html('<tr><td colspan="9" class="empty-note">No matching donations found. <button type="button" class="btn btn-outline btn-xs js-reset-filters-inline">Reset Filters</button></td></tr>');
          return;
        }

        items.forEach(function (d) {
          const cardHtml = `
            <article class="donation-card">
              <div class="card-media">
                <img src="${escHtml(d.image_url)}" alt="${escHtml(d.food_name)}">
                <span class="badge ${escHtml(d.badge_class)} card-status-pill">${escHtml(d.status)}</span>
                <span class="card-category-pill">${escHtml(d.category)}</span>
              </div>
              <div class="card-body">
                <div class="card-ref">${escHtml(d.reference_number)}</div>
                <h3 class="card-title">${escHtml(d.food_name)}</h3>
                <p class="card-meta"><strong>Available:</strong> ${escHtml(d.qty_display)} <span class="text-muted">(of ${escHtml(d.total_qty_display)})</span></p>
                <p class="card-meta"><strong>Donor:</strong> ${escHtml(d.donor_display)}</p>
                <p class="card-meta"><strong>Location:</strong> ${escHtml(d.city)} — ${escHtml(d.pickup_address.slice(0, 48))}</p>
                <p class="card-meta"><strong>Expires:</strong> ${escHtml(d.expiry_datetime)} <span class="time-chip">${escHtml(d.time_remaining)}</span></p>
              </div>
              <div class="card-footer">
                <a href="${escHtml(d.detail_url)}" class="btn btn-primary btn-sm btn-block">${d.is_claimable ? 'View &amp; Request Food' : 'View Details'}</a>
              </div>
            </article>
          `;
          $cards.append(cardHtml);

          const rowHtml = `
            <tr>
              <td><code>${escHtml(d.reference_number)}</code></td>
              <td><strong>${escHtml(d.food_name)}</strong></td>
              <td>${escHtml(d.category)}</td>
              <td><strong>${escHtml(d.qty_display)}</strong></td>
              <td>${escHtml(d.donor_display)}</td>
              <td>${escHtml(d.city)}</td>
              <td>${escHtml(d.expiry_datetime)} <small class="block text-muted">${escHtml(d.time_remaining)}</small></td>
              <td><span class="badge ${escHtml(d.badge_class)}">${escHtml(d.status)}</span></td>
              <td><a href="${escHtml(d.detail_url)}" class="btn btn-primary btn-xs">${d.is_claimable ? 'Request' : 'View'}</a></td>
            </tr>
          `;
          $tbody.append(rowHtml);
        });
      }

      function fetchDonations() {
        const params = $('#donationFilterForm').serialize();
        $.getJSON(RePlate.buildUrl('api/donations_api.php') + '?' + params)
          .done(function (res) {
            if (res.success) {
              renderDonations(res.donations || []);
            }
          })
          .fail(function () {
            $('#donationResultCount').text('Unable to load donations.');
          });
      }

      $('#donationFilterForm input').on('input', function () {
        clearTimeout(fetchTimer);
        fetchTimer = setTimeout(fetchDonations, 260);
      });
      $('#donationFilterForm select').on('change', fetchDonations);

      $('#resetFiltersBtn').on('click', function () {
        $('#donationFilterForm')[0].reset();
        fetchDonations();
      });

      $(document).on('click', '.js-reset-filters-inline', function () {
        $('#donationFilterForm')[0].reset();
        fetchDonations();
      });

      $('#viewCardsBtn').on('click', function () {
        currentView = 'cards';
        $(this).addClass('btn-primary active').removeClass('btn-outline');
        $('#viewTableBtn').removeClass('btn-primary active').addClass('btn-outline');
        $('#donationsCardsContainer').show();
        $('#donationsTableContainer').prop('hidden', true).hide();
      });

      $('#viewTableBtn').on('click', function () {
        currentView = 'table';
        $(this).addClass('btn-primary active').removeClass('btn-outline');
        $('#viewCardsBtn').removeClass('btn-primary active').addClass('btn-outline');
        $('#donationsCardsContainer').hide();
        $('#donationsTableContainer').prop('hidden', false).show();
      });

      fetchDonations();
    }
  });
})(jQuery);
