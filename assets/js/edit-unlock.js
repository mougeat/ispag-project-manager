window.ispagT = window.ispagT || function (s) { return s; }; // traductions des textes JS (voir includes/js-strings.php)

/**
 * Article bloqué : le client demande sa réouverture, ISPAG autorise ou refuse. Bandeau rendu par ISPAG_Edit_Unlock::note_html().
 */
jQuery(function ($) {
    'use strict';

    var typed = {};   // texte gardé par article : rien n'est perdu si l'envoi échoue

    function field(id, label) {
        return '<label style="display:block;margin-top:14px;text-align:left;font-size:14px">' + $('<i>').text(label).html() +
            '<textarea class="ispag-lock-text" data-article-id="' + id + '" maxlength="' + (ispag_edit_unlock.max || 2000) + '" style="display:block;width:100%;min-height:100px;box-sizing:border-box;margin-top:6px;font:inherit">' +
            $('<i>').text(typed[id] || '').html() + '</textarea></label>';
    }

    $(document).on('input', '.ispag-lock-text', function () { typed[$(this).data('article-id')] = this.value; });

    function send($note, id, data) {
        var $btn = $note.find('.ispag-lock-btn').prop('disabled', true);
        $.ajax({
            url: ispag_edit_unlock.ajax_url, type: 'POST', dataType: 'json',
            data: $.extend({ security: ispag_edit_unlock.nonce, article_id: id, message: typed[id] || '' }, data)
        }).done(function (r) {
            if (!r || !r.success) { fail(r); return; }
            delete typed[id];
            $note.replaceWith(r.data.html);
            window.ispagAlert(r.data.message);
        }).fail(function (xhr) { fail(xhr.responseJSON); });

        function fail(r) {
            $btn.prop('disabled', false);
            window.ispagAlert((r && r.data && r.data.message) || ispagT('A connection error occurred.'));
        }
    }

    $(document).on('click', '.ispag-lock-btn', async function (e) {
        e.preventDefault();
        e.stopPropagation();
        var $btn = $(this), $note = $btn.closest('.ispag-lock-note'), id = $note.data('article-id'), todo = $btn.data('do'), answer;

        if (todo === 'request') {
            // Date de retour d'ISPAG, préparée et échappée par le serveur (vide si quelqu'un est présent)
            var notice = $btn.attr('data-details') || '';
            if (notice) notice = '<span style="display:block;text-align:left;font-size:14px;background:#fff8e5;border-left:4px solid #dba617;padding:10px 12px">' + notice + '</span>';
            answer = window.ispagConfirm(notice + field(id, ispagT('What do you want to change?')), { labelOk: ispagT('Send request'), labelCancel: ispagT('Cancel') });
            $('.ispag-lock-text').last().trigger('focus');
            if (await answer !== true) return;
            if (!(typed[id] || '').trim()) { window.ispagAlert(ispagT('Describe what you want to change.')); return; }
            send($note, id, { action: 'ispag_request_edit_unlock' });
        } else if (todo === 'decide') {
            // Détails préparés et échappés par le serveur
            answer = await window.ispagConfirm('<span style="display:block;text-align:left;font-size:14px;max-height:45vh;overflow:auto">' + $btn.attr('data-details') + '</span>' + field(id, ispagT('Message for the customer (optional)')), {
                labelOk: ispagT('Allow the change'), labelAlt: ispagT('Decline'), labelCancel: ispagT('Cancel')
            });
            if (answer === true || answer === 'alt') send($note, id, { action: 'ispag_decide_edit_unlock', decision: answer === true ? 'approve' : 'refuse' });
        } else if (todo === 'lock') {
            send($note, id, { action: 'ispag_decide_edit_unlock', decision: 'lock' });
        }
    });
});
