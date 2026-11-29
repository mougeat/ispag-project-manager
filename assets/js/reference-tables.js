window.ispagT = window.ispagT || function (s) { return s; }; // traductions des textes JS (voir includes/js-strings.php)
/* ISPAG Settings → Reference tables : sélecteur de couleur et de média */
jQuery(function ($) {
    $('.ispag-ref-color').wpColorPicker();

    var frame;
    $(document).on('click', '.ispag-ref-pick', function (e) {
        e.preventDefault();
        var $box = $(this).closest('.ispag-ref-media');
        if (!frame) {
            frame = wp.media({ title: ispagT('Choose an image'), button: { text: ispagT('Select') }, multiple: false, library: { type: 'image' } });
        }
        frame.off('select').on('select', function () {
            var a = frame.state().get('selection').first().toJSON();
            $box.find('input[type=hidden]').val(a.id);
            var url = (a.sizes && a.sizes.thumbnail) ? a.sizes.thumbnail.url : a.url;
            $box.find('.ispag-ref-media-preview').html('<img src="' + url + '" alt="" style="height:40px;width:auto;">');
        });
        frame.open();
    });
    // Glisser-déposer des lignes (tables 'sortable') : la liste complète des ids est envoyée à chaque dépôt et le serveur renumérote l'ordre
    var $table = $('.ispag-ref-list[data-sortable="1"]');
    if ($table.length && $.fn.sortable) {
        var $body = $table.children('tbody'), before = [], $status = $('.ispag-ref-status');
        var ids = function () { return $body.children('tr[data-id]').map(function () { return $(this).data('id'); }).get(); };
        var say = function (msg, isError) {
            $status.text(msg).toggleClass('is-error', !!isError);
            if (!isError) setTimeout(function () { $status.text(''); }, 3000);
        };
        $body.sortable({
            items: '> tr[data-id]',
            handle: '.ispag-ref-handle',
            axis: 'y',
            cursor: 'grabbing',
            tolerance: 'pointer',
            placeholder: 'ispag-ref-placeholder',
            // Garde la largeur des colonnes pendant le déplacement
            helper: function (e, tr) {
                var $cells = tr.children(), $clone = tr.clone().removeAttr('data-id'); // sans data-id : la copie n'est pas une ligne de la liste
                $clone.children().each(function (i) { $(this).width($cells.eq(i).width()); });
                return $clone;
            },
            start: function (e, ui) {
                before = ids();
                ui.placeholder.html('<td colspan="' + ui.item.children().length + '" style="height:' + ui.item.height() + 'px;"></td>');
            },
            update: function () {
                var now = ids();
                if (now.join(',') === before.join(',')) return;
                say(ispagT('Saving…'));
                $.post(ISPAG_REF.ajax, { action: 'ispag_ref_reorder', nonce: ISPAG_REF.nonce, tab: $table.data('tab'), ids: now })
                    .done(function (res) {
                        if (!res || !res.success) { restore(res && res.data && res.data.message); return; }
                        var col = $table.data('order-col');
                        $.each(res.data.order, function (id, pos) {
                            $body.children('tr[data-id="' + id + '"]').children('td[data-col="' + col + '"]').text(pos);
                        });
                        say(ispagT('Order saved.'));
                    })
                    .fail(function (xhr) {
                        var m = xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message;
                        restore(m);
                    });
            }
        });
        // Échec : remet les lignes dans l'ordre d'avant le dépôt
        var restore = function (message) {
            $.each(before, function (i, id) { $body.append($body.children('tr[data-id="' + id + '"]')); });
            say(message || ispagT('The order could not be saved.'), true);
        };
    }

    // Modification en masse : case « tout sélectionner »
    $(document).on('change', '.ispag-ref-sel-all', function () {
        $(this).closest('table').find('.ispag-ref-sel').prop('checked', this.checked);
    });

    $(document).on('click', '.ispag-ref-clear', function (e) {
        e.preventDefault();
        var $box = $(this).closest('.ispag-ref-media');
        $box.find('input[type=hidden]').val(0);
        $box.find('.ispag-ref-media-preview').empty();
    });
});
