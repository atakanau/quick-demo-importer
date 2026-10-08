(function ($) {
	'use strict';


	var selectedDemo = null;
	var stepKeys = [];
	var current = 0;
	var running = false;

	function showSelectionView() {
		$('#qdimp-import-panel').prop('hidden', true);
		$('#qdimp-demo-selection').prop('hidden', false);
		$('#qdimp-custom-profile').prop('hidden', false);
	}

	function showImportView() {
		$('#qdimp-demo-selection').prop('hidden', true);
		$('#qdimp-custom-profile').prop('hidden', true);
		$('#qdimp-import-panel').prop('hidden', false);
	}

	function setStepStatus($item, status, message) {
		$item
			.removeClass('is-running is-success is-error')
			.addClass('is-' + status);

		var $icon = $item.find('.qdimp-step-status');
		$icon
			.removeClass('dashicons-marker dashicons-update dashicons-yes-alt dashicons-warning')
			.addClass(
				status === 'running'
					? 'dashicons-update'
					: status === 'success'
						? 'dashicons-yes-alt'
						: status === 'error'
							? 'dashicons-warning'
							: 'dashicons-marker'
			);

		var $msg = $item.find('.qdimp-step-message');
		if (message) {
			$msg.text(message).prop('hidden', false);
		} else {
			$msg.text('').prop('hidden', true);
		}
	}

	function buildStepsList(steps) {
		var $list = $('#qdimp-steps-list');
		$list.empty();
		stepKeys = [];
		$.each(steps, function (key, step) {
			stepKeys.push(key);
			var $li = $('<li class=\"qdimp-step"/>').attr('data-step', key);
			$li.append($('<span class=\"qdimp-step-status dashicons dashicons-marker" aria-hidden="true"/>'));
			$li.append($('<strong class=\"qdimp-step-label"/>').text(step.label));
			$li.append($('<span class=\"qdimp-step-description"/>').text(step.description));
			$li.append($('<span class=\"qdimp-step-message" hidden/>'));
			$list.append($li);
		});
	}

	function runNextStep() {
		if (current >= stepKeys.length) {
			running = false;
			$('.qdimp-step.is-running').each(function () {
				setStepStatus($(this), 'success', qdimpAdmin.i18n.success);
			});
			$('#qdimp-start-import').prop('disabled', false).text(qdimpAdmin.i18n.start);
			window.alert(qdimpAdmin.i18n.completed);
			return;
		}

		var step = stepKeys[current];
		var $item = $('.qdimp-step[data-step=\"' + step + '\"]');

		setStepStatus($item, 'running', qdimpAdmin.i18n.running);

		$.ajax({
			url: qdimpAdmin.ajaxUrl,
			type: 'POST',
			dataType: 'json',
			data: {
				action: 'qdimp_run_step',
				nonce: qdimpAdmin.nonce,
				demo: selectedDemo,
				step: step
			}
		})
			.done(function (response) {
				if (response && response.success) {
					setStepStatus(
						$item,
						'success',
						response.data && response.data.message
							? response.data.message
							: qdimpAdmin.i18n.success
					);
					current += 1;
					runNextStep();
				} else {
					var msg =
						response && response.data && response.data.message
							? response.data.message
							: qdimpAdmin.i18n.error;
					setStepStatus($item, 'error', msg);
					running = false;
					$('#qdimp-start-import').prop('disabled', false).text(qdimpAdmin.i18n.start);
				}
			})
			.fail(function (xhr) {
				var msg = qdimpAdmin.i18n.error;
				if (xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message) {
					msg = xhr.responseJSON.data.message;
				}
				setStepStatus($item, 'error', msg);
				running = false;
				$('#qdimp-start-import').prop('disabled', false).text(qdimpAdmin.i18n.start);
			});
	}

	$('#qdimp-ensure-importer').on('click', function () {
		var $btn = $(this);
		var $msg = $('#qdimp-importer-message');
		$btn.prop('disabled', true).text(qdimpAdmin.i18n.running);
		$msg.prop('hidden', true).removeClass('is-success is-error');

		$.ajax({
			url: qdimpAdmin.ajaxUrl,
			type: 'POST',
			dataType: 'json',
			data: {
				action: 'qdimp_ensure_importer',
				nonce: qdimpAdmin.nonce
			}
		})
			.done(function (response) {
				if (response && response.success) {
					$msg
						.text(response.data && response.data.message ? response.data.message : qdimpAdmin.i18n.importerReady)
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
					$btn.prop('disabled', false).text(qdimpAdmin.i18n.installImporter);
				}
			})
			.fail(function (xhr) {
				var msg = qdimpAdmin.i18n.error;
				if (xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message) {
					msg = xhr.responseJSON.data.message;
				}
				$msg.text(msg).addClass('is-error').prop('hidden', false);
				$btn.prop('disabled', false).text(qdimpAdmin.i18n.installImporter);
			});
	});

	$(document).on('click', '.qdimp-select-demo', function () {
		var $card = $(this).closest('.qdimp-demo-card');
		var demo = $card.data('demo');
		var name = $card.find('.qdimp-demo-name').text();

		selectedDemo = demo;
		$('#qdimp-selected-demo-title').text(name);
		showImportView();
		$('#qdimp-start-import').prop('disabled', true).text(qdimpAdmin.i18n.running);
		$('#qdimp-steps-list').empty();

		$.ajax({
			url: qdimpAdmin.ajaxUrl,
			type: 'POST',
			dataType: 'json',
			data: {
				action: 'qdimp_get_steps',
				nonce: qdimpAdmin.nonce,
				demo: demo
			}
		})
			.done(function (response) {
				if (response && response.success && response.data && response.data.steps) {
					var steps = response.data.steps;
					if ($.isEmptyObject(steps)) {
						window.alert(qdimpAdmin.i18n.noSteps);
						$('#qdimp-start-import').prop('disabled', true).text(qdimpAdmin.i18n.start);
						return;
					}
					buildStepsList(steps);
					$('#qdimp-start-import').prop('disabled', false).text(qdimpAdmin.i18n.start);
				} else {
					var msg =
						response && response.data && response.data.message
							? response.data.message
							: qdimpAdmin.i18n.error;
					window.alert(msg);
					showSelectionView();
				}
			})
			.fail(function (xhr) {
				var msg = qdimpAdmin.i18n.error;
				if (xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message) {
					msg = xhr.responseJSON.data.message;
				}
				window.alert(msg);
				showSelectionView();
			});
	});

	$('#qdimp-back-to-demos').on('click', function () {
		if (running) {
			return;
		}
		selectedDemo = null;
		stepKeys = [];
		showSelectionView();
		$('#qdimp-steps-list').empty();
		$('#qdimp-start-import').prop('disabled', true);
	});

	$('#qdimp-start-import').on('click', function () {
		if (running || !selectedDemo || stepKeys.length === 0) {
			return;
		}
		running = true;
		current = 0;
		$(this).prop('disabled', true).text(qdimpAdmin.i18n.running);
		$('.qdimp-step').each(function () {
			setStepStatus($(this), 'pending', '');
		});
		runNextStep();
	});
})(jQuery);
