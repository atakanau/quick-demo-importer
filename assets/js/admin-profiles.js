(function ($) {
	'use strict';


	function readProfileJson() {
		var text = $('#qdimp-profile-json').val();
		return text ? String(text).trim() : '';
	}

	$('#qdimp-profile-file').on('change', function (e) {
		var file = e.target.files && e.target.files[0];
		if (!file) {
			return;
		}
		var reader = new FileReader();
		reader.onload = function () {
			$('#qdimp-profile-json').val(typeof reader.result === 'string' ? reader.result : '');
		};
		reader.readAsText(file);
	});

	$('#qdimp-import-profile').on('click', function () {
		var $btn = $(this);
		var $msg = $('#qdimp-profile-message');
		var json = readProfileJson();
		if (!json) {
			window.alert(qdimpAdmin.i18n.profileEmpty);
			return;
		}
		$btn.prop('disabled', true).text(qdimpAdmin.i18n.running);
		$msg.prop('hidden', true).removeClass('is-success is-error');
		$.ajax({
			url: qdimpAdmin.ajaxUrl,
			type: 'POST',
			dataType: 'json',
			data: {
				action: 'qdimp_import_profile',
				nonce: qdimpAdmin.nonce,
				profile_json: json
			}
		})
			.done(function (response) {
				if (response && response.success) {
					$msg
						.text(
							response.data && response.data.message
								? response.data.message
								: qdimpAdmin.i18n.profileImported
						)
						.addClass('is-success')
						.prop('hidden', false);
					window.setTimeout(function () {
						window.location.reload();
					}, 800);
				} else {
					var msg =
						response && response.data && response.data.message
							? response.data.message
							: qdimpAdmin.i18n.error;
					$msg.text(msg).addClass('is-error').prop('hidden', false);
					$btn.prop('disabled', false).text(qdimpAdmin.i18n.importProfile);
				}
			})
			.fail(function (xhr) {
				var msg = qdimpAdmin.i18n.error;
				if (xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message) {
					msg = xhr.responseJSON.data.message;
				}
				$msg.text(msg).addClass('is-error').prop('hidden', false);
				$btn.prop('disabled', false).text(qdimpAdmin.i18n.importProfile);
			});
	});

	$(document).on('click', '.qdimp-delete-profile', function (e) {
		e.preventDefault();
		e.stopPropagation();
		var slug = $(this).data('demo');
		if (!slug) {
			return;
		}
		if (!window.confirm(qdimpAdmin.i18n.confirmDelete)) {
			return;
		}
		var $card = $(this).closest('.qdimp-demo-card');
		var $btn = $(this);
		$btn.prop('disabled', true);
		$.ajax({
			url: qdimpAdmin.ajaxUrl,
			type: 'POST',
			dataType: 'json',
			data: {
				action: 'qdimp_delete_profile',
				nonce: qdimpAdmin.nonce,
				demo: slug
			}
		})
			.done(function (response) {
				if (response && response.success) {
					$card.fadeOut(200, function () {
						$(this).remove();
					});
				} else {
					var msg =
						response && response.data && response.data.message
							? response.data.message
							: qdimpAdmin.i18n.error;
					window.alert(msg);
					$btn.prop('disabled', false);
				}
			})
			.fail(function (xhr) {
				var msg = qdimpAdmin.i18n.error;
				if (xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message) {
					msg = xhr.responseJSON.data.message;
				}
				window.alert(msg);
				$btn.prop('disabled', false);
			});
	});
})(jQuery);
