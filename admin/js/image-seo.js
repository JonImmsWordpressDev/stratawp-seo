/* global jQuery, swpsImageSeo */
(function ($) {
    'use strict';

    var BATCH_SIZE = 20;
    var $btn      = $('#swps-img-bulk-fix');
    var $status   = $('#swps-img-status');
    var $missing  = $('#swps-img-missing');

    if (!$btn.length) return;

    function setStatus(msg) {
        $status.text(msg);
    }

    // `before` is the lowest image ID handled so far: images that got no alt
    // text stay missing, so the next batch starts below them, not on them again.
    function fixBatch(totals, before) {
        return $.post(swpsImageSeo.ajaxUrl, {
            action: 'swps_image_seo_fix',
            nonce:  swpsImageSeo.nonce,
            batch:  BATCH_SIZE,
            before: before
        }).then(function (resp) {
            if (!resp || !resp.success) {
                throw new Error((resp && resp.data && resp.data.message) || swpsImageSeo.i18n.failed);
            }
            var data      = resp.data;
            var next      = {
                fixed:   totals.fixed + (data.fixed || 0),
                skipped: totals.skipped + (data.skipped || 0)
            };
            var remaining = data.remaining || 0;
            $missing.text(remaining.toLocaleString());

            if ((data.attempted || 0) === 0 || remaining === 0 || !data.next) {
                return next;
            }
            setStatus(
                swpsImageSeo.i18n.fixing + ' (' + next.fixed + ' fixed, ' + remaining + ' remaining)'
            );
            return fixBatch(next, data.next);
        });
    }

    $btn.on('click', function () {
        $btn.prop('disabled', true);
        setStatus(swpsImageSeo.i18n.scanning);

        fixBatch({ fixed: 0, skipped: 0 }, 0)
            .then(function (totals) {
                var template = totals.fixed === 1 ? swpsImageSeo.i18n.fixedOne : swpsImageSeo.i18n.fixedMany;
                var msg      = template.replace('%d', totals.fixed);
                if (totals.skipped > 0) {
                    msg += ' ' + swpsImageSeo.i18n.skipped.replace('%d', totals.skipped);
                }
                setStatus(msg + ' ' + swpsImageSeo.i18n.done);
            })
            .fail(function (err) {
                setStatus((err && err.message) ? err.message : swpsImageSeo.i18n.failed);
            })
            .always(function () {
                $btn.prop('disabled', $missing.text() === '0');
            });
    });
}(jQuery));
