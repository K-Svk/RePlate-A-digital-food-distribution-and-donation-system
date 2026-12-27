/**
 * RePlate Administrator Console: Tabs, Charts & Management Actions
 */

(function ($) {
  $(function () {
    // Tab switching
    $('#adminTabs').on('click', '.tab-btn', function () {
      const tab = $(this).data('tab');
      $('#adminTabs .tab-btn').removeClass('active');
      $(this).addClass('active');
      $('.tab-panel').removeClass('active');
      $(`.tab-panel[data-tab-panel="${tab}"]`).addClass('active');
    });

    // Load Chart.js analytics
    if ($('#monthlyChart').length && typeof Chart !== 'undefined') {
      $.getJSON(RePlate.buildUrl('api/admin_api.php?action=stats')).done(function (res) {
        if (!res.success) return;

        const monthly = res.monthly || [];
        new Chart(document.getElementById('monthlyChart'), {
          type: 'bar',
          data: {
            labels: monthly.map(m => m.label),
            datasets: [
              {
                label: 'Listed Qty',
                data: monthly.map(m => Number(m.total_listed_qty)),
                backgroundColor: '#86efac',
                borderColor: '#15803d',
                borderWidth: 1
              },
              {
                label: 'Redistributed Qty',
                data: monthly.map(m => Number(m.redistributed_qty)),
                backgroundColor: '#14532d'
              }
            ]
          },
          options: { responsive: true, plugins: { legend: { position: 'bottom' } } }
        });

        const cats = res.categories || [];
        new Chart(document.getElementById('categoryChart'), {
          type: 'doughnut',
          data: {
            labels: cats.map(c => c.category),
            datasets: [{
              data: cats.map(c => Number(c.cnt)),
              backgroundColor: ['#14532d', '#16a34a', '#f59e0b', '#0284c7', '#7c3aed', '#db2777', '#65a30d', '#64748b']
            }]
          },
          options: { responsive: true, plugins: { legend: { position: 'bottom' } } }
        });

        const reqs = res.requests || [];
        new Chart(document.getElementById('requestsChart'), {
          type: 'bar',
          data: {
            labels: reqs.map(r => r.status),
            datasets: [{
              label: 'Requests',
              data: reqs.map(r => Number(r.cnt)),
              backgroundColor: ['#f59e0b', '#16a34a', '#14532d', '#dc2626', '#6b7280']
            }]
          },
          options: {
            responsive: true,
            plugins: { legend: { display: false } },
            scales: { y: { beginAtZero: true, ticks: { precision: 0 } } }
          }
        });
      });
    }

    // Verify / Reject NGO
    $(document).on('click', '.js-verify-ngo', function () {
      const userId = $(this).data('id');
      const decision = $(this).data('decision');
      RePlate.confirmDialog(
        decision === 'verified' ? 'Verify NGO Account' : 'Reject NGO Verification',
        `Are you sure you want to mark this NGO as ${decision}?`,
        function () {
          $.post(RePlate.buildUrl('api/admin_api.php'), {
            action: 'verify_ngo',
            user_id: userId,
            decision: decision,
            csrf_token: RePlate.csrfToken
          }).done(function (res) {
            if (res.success) {
              RePlate.showToast(res.message, 'success');
              setTimeout(function () { window.location.href = RePlate.buildUrl('admin.php?tab=verification'); }, 650);
            }
          }).fail(function (xhr) {
            RePlate.showToast(xhr.responseJSON?.message || 'Action failed.', 'error');
          });
        }
      );
    });

    // Add User (Admin)
    $('#adminAddUserForm').on('submit', function (e) {
      e.preventDefault();
      const $form = $(this);
      $.post(RePlate.buildUrl('api/admin_api.php'), $form.serialize())
        .done(function (res) {
          if (res.success) {
            RePlate.showToast(res.message, 'success');
            setTimeout(function () { window.location.href = RePlate.buildUrl('admin.php?tab=users'); }, 700);
          }
        })
        .fail(function (xhr) {
          RePlate.showToast(xhr.responseJSON?.message || 'Failed to create user.', 'error');
        });
    });

    // Activate / Suspend User
    $(document).on('click', '.js-user-status', function () {
      const userId = $(this).data('id');
      const status = $(this).data('status');
      RePlate.confirmDialog(
        'Update User Status',
        `Change this user account status to "${status}"?`,
        function () {
          $.post(RePlate.buildUrl('api/admin_api.php'), {
            action: 'update_user_status',
            user_id: userId,
            status: status,
            csrf_token: RePlate.csrfToken
          }).done(function (res) {
            if (res.success) {
              RePlate.showToast(res.message, 'success');
              setTimeout(function () { window.location.href = RePlate.buildUrl('admin.php?tab=users'); }, 650);
            }
          }).fail(function (xhr) {
            RePlate.showToast(xhr.responseJSON?.message || 'Update failed.', 'error');
          });
        }
      );
    });

    // Admin Remove Donation
    $(document).on('click', '.js-admin-remove-donation', function () {
      const donationId = $(this).data('id');
      const ref = $(this).data('ref');
      RePlate.confirmDialog(
        'Remove Inappropriate / Invalid Listing',
        `Remove food donation ${ref}? Any pending collection requests on it will be closed.`,
        function () {
          $.post(RePlate.buildUrl('api/admin_api.php'), {
            action: 'remove_donation',
            donation_id: donationId,
            csrf_token: RePlate.csrfToken
          }).done(function (res) {
            if (res.success) {
              RePlate.showToast(res.message, 'success');
              setTimeout(function () { window.location.href = RePlate.buildUrl('admin.php?tab=donations'); }, 650);
            }
          }).fail(function (xhr) {
            RePlate.showToast(xhr.responseJSON?.message || 'Could not remove listing.', 'error');
          });
        }
      );
    });

    // Update Complaint Status
    $(document).on('click', '.js-save-complaint', function () {
      const id = $(this).data('id');
      const status = $(`.js-complaint-status[data-id="${id}"]`).val();
      const notes = window.prompt('Optional admin resolution note (leave blank to skip):', '') || '';

      $.post(RePlate.buildUrl('api/admin_api.php'), {
        action: 'update_complaint',
        complaint_id: id,
        status: status,
        admin_notes: notes,
        csrf_token: RePlate.csrfToken
      }).done(function (res) {
        if (res.success) {
          RePlate.showToast(res.message, 'success');
          setTimeout(function () { window.location.href = RePlate.buildUrl('admin.php?tab=complaints'); }, 650);
        }
      }).fail(function (xhr) {
        RePlate.showToast(xhr.responseJSON?.message || 'Failed to update complaint.', 'error');
      });
    });
  });
})(jQuery);
