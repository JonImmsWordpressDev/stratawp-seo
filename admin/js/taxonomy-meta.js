/**
 * StrataWP SEO: OG Image picker on the term edit screen.
 */
(function ($) {
    'use strict';

    $(function () {
        var $input   = $('#swps-tax-og-image');
        var $button  = $('#swps-tax-og-image-select');
        var $preview = $('#swps-tax-og-image-preview');
        var frame;

        if (!$input.length || !$button.length || typeof wp === 'undefined' || !wp.media) {
            return;
        }

        function updatePreview() {
            var url = $.trim($input.val());
            $preview.find('img').attr('src', url);
            $preview.prop('hidden', !/^https?:\/\//i.test(url));
        }

        $button.on('click', function (e) {
            e.preventDefault();
            if (!frame) {
                var l10n = window.swpsTaxonomyMeta || {};
                frame = wp.media({
                    title: l10n.title,
                    button: { text: l10n.button },
                    library: { type: 'image' },
                    multiple: false
                });
                frame.on('select', function () {
                    var attachment = frame.state().get('selection').first().toJSON();
                    $input.val(attachment.url).trigger('input');
                });
            }
            frame.open();
        });

        $input.on('input change', updatePreview);
    });
})(jQuery);
