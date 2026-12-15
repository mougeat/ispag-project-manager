window.ispagT = window.ispagT || function (s) { return s; }; // traductions des textes JS (voir includes/js-strings.php)
jQuery(document).ready(function($) {
    // Écoute l'événement de clic sur le bouton de duplication
    $(document).off('click', '#ispag-duplicate-btn').on('click', '#ispag-duplicate-btn', async function(e){
        e.preventDefault();
        e.stopPropagation();
        
        var button = $(this);
        var dealId = button.data('deal-id');
        var statusElement = $('#ispag-status-' + dealId);

        const confirmed = await ispagConfirm(
            ispag_texts.would_you_replicate_project + ' ?',
            {
                labelOk: ispag_texts.replicate,
                labelCancel: ispag_texts.cancel,
                danger: false,
            }
        );

        if (!confirmed) {
            // console.log("❌ [BUTTON] Duplication annulée par l'utilisateur.");
            return;
        }
        
        if (!dealId) {
            statusElement.text(ispagT('Error: Missing project ID.')).css('color', 'red');
            return;
        }

        // Projet lié à un deal du CRM (workflow « lier au projet ») : la nouvelle version doit-elle prendre la place de l'ancienne ?
        var relinkDeals = 0;
        var linked = [];
        try {
            var r = await $.post(ispag_ajax.ajax_url, { action: 'ispag_duplicate_project_deals', security: ispag_ajax.nonce, deal_id: dealId });
            if (r && r.success && r.data && r.data.deals) linked = r.data.deals;
        } catch (err) { linked = []; }   // la vérification n'empêche pas la duplication
        if (linked.length) {
            var esc = function (t) { return $('<div>').text(t).html(); };
            var names = linked.map(function (d) { return '<strong>' + esc(d.name) + '</strong>'; }).join('<br>');
            var relink = await ispagConfirm(
                esc(ispagT('This project is linked to the deal:')) + '<br>' + names + '<br><br>' +
                esc(ispagT('Link the new version to this deal instead of the old one?')),
                {
                    labelOk: ispagT('Yes, link the new version'),
                    labelCancel: ispagT('No, keep the old version linked'),
                    danger: false,
                }
            );
            relinkDeals = relink === true ? 1 : 0;
        }

        // 1. Mise à jour de l'interface utilisateur (UI)
        button.prop('disabled', true).text(ispagT('Duplication in progress...'));
        statusElement.text(ispagT('Please wait...')).css('color', 'orange');

        // 2. Appel AJAX
        $.ajax({
            url: ispag_ajax.ajax_url, // URL définie par wp_localize_script
            type: 'POST',
            data: {
                action: 'ispag_duplicate_project', // L'action WordPress
                security: ispag_ajax.nonce,        // Le nonce de sécurité
                deal_id: dealId,
                relink_deals: relinkDeals
            },
            success: function(response) {
                // LIGNE DE LOG CRUCIALE : Affiche la réponse JSON complète du serveur
//                console.log('Réponse AJAX Succès :', response); 
                
                if (response.success) {
                    // Duplication réussie
                    statusElement.text(response.data.message).css('color', 'green');
                    button.text(ispagT('Project duplicated ✔️'));

                    window.location.href = response.data.redirect_url;
                    
                } else {
                    // Duplication échouée (erreur du serveur ou logique PHP)
                    statusElement.text(ispagT('Error: ') + response.data.message).css('color', 'red');
                    button.prop('disabled', false).text(ispagT('Dupliquer le Projet 🔄'));
                }
            },
            error: function(jqXHR, textStatus, errorThrown) {
                // LIGNE DE LOG CRUCIALE : Affiche l'objet XHR en cas d'erreur de connexion HTTP
//                console.log('Réponse AJAX Error HTTP :', jqXHR, textStatus, errorThrown); 
                
                // Error de connexion ou autre erreur HTTP
                statusElement.text(ispagT('AJAX connection error: ') + textStatus).css('color', 'red');
                button.prop('disabled', false).text(ispagT('Dupliquer le Projet 🔄'));
            }
        });
    });
});