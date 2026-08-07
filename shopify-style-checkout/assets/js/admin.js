(function ($) {
	'use strict';

	$(function () {
		var frame;

		$('#ssc_upload_logo').on('click', function (e) {
			e.preventDefault();

			if (frame) {
				frame.open();
				return;
			}

			frame = wp.media({
				title: 'Select checkout logo',
				button: { text: 'Use this logo' },
				multiple: false
			});

			frame.on('select', function () {
				var attachment = frame.state().get('selection').first().toJSON();
				$('#ssc_logo_id').val(attachment.id);
				$('#ssc_logo_preview').html(
					'<img src="' + (attachment.url || '') + '" alt="" />'
				);
				$('#ssc_remove_logo').prop('disabled', false);
			});

			frame.open();
		});

		$('#ssc_remove_logo').on('click', function (e) {
			e.preventDefault();
			$('#ssc_logo_id').val('0');
			$('#ssc_logo_preview').html(
				'<span class="ssc-logo-placeholder">No logo selected — store name will be shown as text.</span>'
			);
			$(this).prop('disabled', true);
		});
	});
})(jQuery);