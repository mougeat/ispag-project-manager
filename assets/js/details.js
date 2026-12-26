window.ispagT = window.ispagT || function (s) { return s; }; // traductions des textes JS (voir includes/js-strings.php)

/**
 * Sommes-nous sur la page d'une commande fournisseur (achat) et non d'un projet ?
 * L'URL « ?poid=123 » ne suffit plus : la page est servie en URL propre (/purchase/123/, /de/purchase/123/, …) sans « poid= ».
 * On se fie donc d'abord au bouton caché de la page achat (data-poid), puis à l'URL (query ou chemin).
 */
function ispagIsPurchasePage() {
    const btn = document.getElementById('ispag-add-article');
    if (btn && btn.dataset && btn.dataset.poid) return true;
    if (window.location.href.indexOf('poid=') !== -1) return true;
    return /\/(purchase|einkaufsdetail|dettaglio-acquisto)\/\d+/i.test(window.location.pathname);
}
// =============================================
// 1. INITIALISATION DES VARIABLES GLOBALES
// =============================================

// Variables globales pour la modal
let modalIsDirty = false;
let modal = document.getElementById("ispag-modal-product");
let modalConfirmation = document.getElementById("confirmationModal");


// =============================================
// FONCTIONS GLOBALES (accessibles partout dans le code)
// =============================================

/** Trame commune fiche / édition : seulement si le thème de la page la met en forme (classe posée par ispag-app-theme). */
function ispagArticleFrame() {
    return document.body.classList.contains('ispag-article-frame') ? '1' : '';
}

/** Champs remplis par le programme (rabais du projet, article standard choisi) : l'en-tête suit, sans marquer la fenêtre comme modifiée. */
function ispagArticleFieldsSet() {
    const form = document.getElementById('ispag-edit-article-form');
    if (form) form.dispatchEvent(new CustomEvent('ispag:article-fields-set', { bubbles: true }));
}

/**
 * Ferme la modal et réinitialise son état.
 */
function closeIspagModal() {
    // console.log("🚪 [UTIL] Fermeture de la modal.");
    $('#ispag-modal-body').html('');
    // Les boutons de la dernière édition (« Saving… », « Enregistrer ») ne doivent pas survivre à la fermeture
    $('#ispag-modal-product .ispag-modal-footer').empty();
    $('body').removeClass('modal-open');
    if (modal) modal.style.display = "none";
    if (modalConfirmation) modalConfirmation.style.display = "none";
    modalIsDirty = false;
}

/**
 * Marque la modal comme "modifiée" (pour éviter les fermetures accidentelles).
 */
function markModalAsDirty() {
    // console.log("🔄 [UTIL] Modal marquée comme 'dirty'.");
    modalIsDirty = true;
}
/**
 * Gère la demande de fermeture de la modal avec vérification :
 * 1. Champs obligatoires (diamètre, volume, hauteur) non vides (si ils existent).
 * 2. Modifications non enregistrées (modalIsDirty).
 */
async function requestCloseModal() {
// console.log("🔄 [MODAL] Demande de fermeture de la modal. Vérification des conditions...");

    // 1. Vérifier si les champs obligatoires existent dans la modal
    const $diameter = $('select[name="tank[diameter]"]');
    const $volume = $('input[name="tank[volume]"]');
    const $height = $('input[name="tank[height]"]');

    const hasDiameterField = $diameter.length > 0;
    const hasVolumeField = $volume.length > 0;
    const hasHeightField = $height.length > 0;

// console.log(`🔍 [MODAL] Champs détectés : Diamètre=${hasDiameterField}, Volume=${hasVolumeField}, Hauteur=${hasHeightField}`);

    // 2. Vérifier si les champs obligatoires sont vides (uniquement s'ils existent)
    const isDiameterEmpty = hasDiameterField && (!$diameter.val() || $diameter.val() === '');
    const isVolumeEmpty = hasVolumeField && (!$volume.val() || $volume.val() === '' || parseFloat($volume.val()) <= 0);
    const isHeightEmpty = hasHeightField && (!$height.val() || $height.val() === '' || parseFloat($height.val()) <= 0);

    // 3. Si au moins un champ obligatoire existe ET est vide, afficher une alerte
    if ((hasDiameterField && isDiameterEmpty) || (hasVolumeField && isVolumeEmpty) || (hasHeightField && isHeightEmpty)) {
        const message = ispag_texts?.modal_missing_fields_warning ||
                       "The Diameter, Volume, and Height fields are mandatory. Do you want to leave without filling them in?";
 
// console.log("⚠️ [MODAL] Champs obligatoires manquants ou vides.");
        const confirmed = await ispagConfirm(message, {
            labelOk: ispag_texts.continue || "Continuer",
            labelCancel: ispag_texts.cancel || "Annuler",
            danger: true,
        });

        if (!confirmed) {
// console.log("❌ [MODAL] Fermeture annulée : champs obligatoires manquants.");
            return; // Empêcher la fermeture
        }
    }

    // 4. Vérifier s'il y a des modifications non enregistrées
    if (modalIsDirty) {
        const warning = (typeof ispag_texts !== 'undefined')
            ? ispag_texts.modal_unsaved_changes_warning
            : "Do you want to leave without saving your changes?";

// console.log("⚠️ [MODAL] Modifications non enregistrées détectées.");
        const confirmed = await ispagConfirm(warning + ' ?', {
            labelOk: ispag_texts.quit_without_saving || "Quitter sans enregistrer",
            labelCancel: ispag_texts.cancel || "Annuler",
            danger: true,
        });

        if (!confirmed) {
// console.log("❌ [MODAL] Fermeture annulée par l'utilisateur (modifications non enregistrées).");
            return; // Empêcher la fermeture
        }
    }

    // 5. Si tout est OK, fermer la modal
// console.log("✅ [MODAL] Fermeture confirmée.");
    closeIspagModal();
}

// =============================================
// 2. CHARGEMENT INITIAL AVEC JQUERY
// =============================================
document.addEventListener("DOMContentLoaded", function () {
// console.log("✅ [JQUERY] $(document).ready() déclenché !");
    reloadArticleList();
});
 
// =============================================
// 3. ÉCOUTEURS DOMContentLoaded
// =============================================
document.addEventListener("DOMContentLoaded", function () {
// console.log("✅ [DOM] DOMContentLoaded déclenché !");

    // Initialiser les événements de base
    attachEditModalEvents();
    attachViewModalEvents();
    bindStandardTitleListener();

    if (!modal) {
        console.warn("⚠️ [DOM] La modal n'existe pas. Arrêt de l'initialisation des événements de fermeture.");
        return;
    }

    // --- Événements de fermeture de la modal ---
    // 1. Bouton croix (X)
    $(document).on('click', '.ispag-modal-close', function (e) {
        e.preventDefault();
// console.log("🚪 [MODAL] Clic sur le bouton de fermeture (croix).");
        requestCloseModal();
    });

    // 2. Clic sur l'overlay (en dehors de la modal)
    $(window).on('click', function (e) {
        if ($(e.target).is(modal)) {
// console.log("🚪 [MODAL] Clic en dehors de la modal (overlay).");
            requestCloseModal();
        }
        if (modalConfirmation && $(e.target).is(modalConfirmation)) {
// console.log("🚪 [MODAL] Clic en dehors de la modal de confirmation.");
            requestCloseModal();
        }
    });

    // 3. Touche Échap
    $(document).on('keydown', function (e) {
        if (e.key === 'Escape' && modal && modal.style.display === 'block') {
// console.log("🚪 [MODAL] Touche Échap pressée.");
            requestCloseModal();
        }
    });

    // 4. Délégation d'événements pour le bouton "Cancel" (pour les modales dynamiques)
    document.addEventListener('click', function(e) {
        const cancelBtn = e.target.closest('.ispag-btn-cancel');
        if (cancelBtn) {
            e.preventDefault();
// console.log('🔄 [MODAL] Clic sur le bouton Cancel détecté via délégation.');
            requestCloseModal();
        }
    });

    // Fenêtre d'affichage : bouton « Modifier » = ferme l'affichage puis ouvre l'édition de la même ligne
    jQuery(document).on('click', '.ispag-av-edit', async function (e) {
        e.preventDefault();
        const id = jQuery(this).data('article-id');
        const $edit = jQuery('.ispag-article[data-article-id="' + id + '"] .ispag-btn-edit').first();
        if (!$edit.length) return;
        await requestCloseModal();
        setTimeout(function () { $edit.trigger('click'); }, 50);
    });

    // Variante : bascule « compté / non compté dans le total » ; la liste et les statistiques se rechargent sans recharger la page
    jQuery(document).on('click', '.ispag-toggle-variant', function(e) {
        e.preventDefault();
        const $article = jQuery(this).closest('.ispag-article');
        $article.addClass('is-loading');
        jQuery.post(ajaxurl, { action: 'ispag_toggle_article_variant', article_id: jQuery(this).data('article-id'), nonce: jQuery(this).data('nonce') })
            .done(function(response) {
                if (response && response.success) { reloadArticleList(); reload_bottom_btn(); }
                else { $article.removeClass('is-loading'); ispagAlert((response && response.data && response.data.message) || 'Error'); }
            })
            .fail(function() { $article.removeClass('is-loading'); ispagAlert(ispagT('AJAX Error')); });
    });

    jQuery(document).on('click', '.ispag-toggle-archive', function(e) {
        e.preventDefault();

        const button = jQuery(this);
        const $article = button.closest('.ispag-article'); // Supposons que chaque article est dans un bloc avec la classe `.ispag-article`
        const articleId = button.data('article-id');
        const nonce = button.data('nonce');

        // Ajoute la classe `is-loading` au bloc article pour le foncer
        $article.addClass('is-loading');

        jQuery.ajax({
            url: ajaxurl,
            type: 'POST',
            data: {
                action: 'ispag_toggle_article_archive',
                article_id: articleId,
                nonce: nonce,
            },
            success: function(response) {
                if (response.success) {
                    // Met à jour le texte et l'icône du bouton
                    const newText = response.data.archive == 1 ? ispag_texts.unarchive : ispag_texts.archive;
                    const newIcon = response.data.archive == 1 ? 'dashicons-backup' : 'dashicons-archive';
                    button.html('<span class="dashicons ' + newIcon + '"></span> ' + newText)
                        .toggleClass('archive-button unarchive-button')
                        .prop('disabled', false);

                    // Recharge la liste des articles ou met à jour l'UI
                    reloadArticleList();
                    reload_bottom_btn();
                } else {
                    ispagAlert(response.data.message || 'Error');
                    button.prop('disabled', false);
                }
            },
            error: function() {
                ispagAlert(ispagT('AJAX Error'));
                button.prop('disabled', false);
            },
            complete: function() {
                // Retire la classe `is-loading` à la fin de la requête (succès ou erreur)
                $article.removeClass('is-loading');
            }
        });
    });

    // --- Écouteur pour les modifications dans la modal ---
    if (modal) {
        modal.addEventListener('change', function (e) {
            if (e.target.matches('input, textarea, select')) {
// console.log("🔄 [MODAL] Modification détectée dans la modal. Marquage comme 'dirty'.");
                markModalAsDirty();
            }
        });
    }

    // ── Soumission du formulaire d'édition ────────────────────────────────
    // console.log("📝 [FORM] Configuration de la soumission du formulaire d'édition...");
    $(document).on('submit', '.ispag-edit-article-form', function (e) {
        e.preventDefault();
        const form = $(this);
        const formId = form.attr('id');
        const submitBtn = $(`button[type="submit"][form="${formId}"]`);
        const cancelBtn = form.find('button[onclick*="closeIspagModal"]');
        const originalBtnHtml = submitBtn.html();
        const articleId = form.data('article-id');
        const is_secondary = form.data('level-secondary'); // Corrigé (sans le préfixe data- en double)
        // const dealId = getUrlParam('deal_id');
        const dealId = form.data('deal-id');
        const poid = form.data('purchase-id'); // Récupère bien data-purchase-id="2694"
        const formData = new URLSearchParams(form.serialize());
        const is_purchase = form.data('source') === 'purchase' ? 'true' : 'false'; // Récupère bien data-source="purchase"
        const $articleList = getArticleListContainer();

// console.log(`📝 [FORM] Soumission du formulaire pour l'article ${articleId}.`);

        submitBtn.prop('disabled', true).addClass('ispag-btn-loading')
                .html('<span class="dashicons dashicons-update spin"></span> Saving...');
        cancelBtn.prop('disabled', true);
        // showSpinner();

        if (dealId) formData.append('deal_id', dealId);
        if (poid) formData.append('poid', poid);

        const payload = { action: 'ispag_save_article', article_id: articleId || 0 };

// console.log('📝 Données envoyées pour sauvegarde :', payload);
        
        
        for (const [key, value] of formData.entries()) {
            payload[key] = value;
        }

        if (form[0]._changeNotes && form[0]._changeNotes.length > 0) {
            payload['change_notes'] = JSON.stringify(form[0]._changeNotes);
        }

        // console.log(payload);


        $articleList.addClass('is-loading');

        $.post(ajaxurl, payload)
            .done(response => {
                if (!response || !response.success || !response.data) {
                    console.error("❌ Réponse serveur invalide ou manquante :", response);
                    const msg = response && response.data && response.data.message;
                    ispagAlert(ispagT("Error: ") + (typeof msg === 'string' && msg ? msg : ispagT("Invalid server response.")));
                    resetButtons(submitBtn, cancelBtn, originalBtnHtml);
                    $articleList.removeClass('is-loading');
                    return;
                }

                const finalArticleId = articleId || response.data.article_id;
                if (!finalArticleId) {
                    console.error("❌ article_id manquant dans la réponse :", response);
                    ispagAlert(ispagT("Error: Missing article ID."));
                    resetButtons(submitBtn, cancelBtn, originalBtnHtml);
                    $articleList.removeClass('is-loading');
                    return;
                }
// console.log(`✅ [FORM] Article ${finalArticleId} enregistré avec succès.`);

                saveTankData(finalArticleId, is_purchase)
                    .done(() => {
                        if (articleId) {
                            const newDiameter = form.find('select[name="tank[diameter]"]').val();
                            const newPressure = form.find('input[name="tank[max_pressure]"]').val();
                            const newTemp = form.find('input[name="tank[temperature]"]').val();
                            const newInsul = form.find('select[name="tank[InsulationThickness]"]').val();

                            // console.log(`🔄 [FORM] Rechargement de la ligne de l'article ${articleId}...`);

                            // La ligne n'est rechargée seule que pour un achat ; pour un projet toute la liste est rechargée : inutile de calculer la ligne en plus
                            const afterRowReload = function (rowHtml) {
                                // Achat : on ne recharge que l'article modifié (pas toute la liste)
                                const $editedRow = $(`.ispag-article[data-article-id="${articleId}"]`);
                                const isPurchaseEdit = (is_purchase === true || is_purchase === 'true');
                                if (isPurchaseEdit && $editedRow.length && typeof rowHtml === 'string' && rowHtml.trim() !== '') {
                                    const $newRow = $(rowHtml);
                                    $editedRow.replaceWith($newRow);
                                    $newRow.filter('.ispag-article').addClass('is-updated');
                                } else {
                                    reloadArticleList();   // recharge aussi le bouton du bas, les statistiques et l'avertissement de coefficient
                                }

                                setTimeout(() => {
                                    const $btnRaccords = jQuery(`.ispag-article[data-id="${articleId}"], .ispag-article[data-article-id="${articleId}"]`).find('#open-tank-fittings-modal');
                                    if ($btnRaccords.length) {
                                        $btnRaccords
                                            .attr('data-tank-diameter', newDiameter)
                                            .attr('data-tank-pression', newPressure)
                                            .attr('data-tank-using-temp', newTemp)
                                            .attr('data-tank-insulation-thickness', newInsul);
                                        // console.log(`✅ [FORM] Mise à jour des données du réservoir pour l'article ${articleId}.`);
                                    }
                                }, 100);

                                attachEditModalEvents();
                                attachViewModalEvents();
                                bindStandardTitleListener();
                                $articleList.removeClass('is-loading');
                                closeIspagModal();
                                $(document).trigger('ispag:article-saved', [articleId]);
                            };
                            if (is_purchase === true || is_purchase === 'true') {
                                $.post(ajaxurl, {
                                    action: 'ispag_reload_article_row',
                                    is_secondary: is_secondary,
                                    article_id: articleId,
                                    is_purchase: is_purchase
                                }, afterRowReload);
                            } else {
                                afterRowReload('');
                            }
                        } else {
                            // console.log("🔄 [FORM] Rechargement de la liste des articles (nouvel article).");
                            // Assistant de création de réservoir : la fenêtre reste ouverte pour les étapes suivantes
                            const wizardActive = document.body.classList.contains('ispag-wizard-on');
                            reloadArticleList(wizardActive);
                            if (wizardActive) resetButtons(submitBtn, cancelBtn, originalBtnHtml);
                            $articleList.removeClass('is-loading');
                        }

                        form[0]._changeNotes = [];
                    })
                    .fail(err => {
                        console.error('❌ [FORM] Error while saving des données du réservoir :', err);
                        ispagAlert(ispagT('Error while saving the technical data') + (err && err.message ? ' : ' + err.message : ''));
                        resetButtons(submitBtn, cancelBtn, originalBtnHtml);
                        $articleList.removeClass('is-loading');
                    });
            })
            .fail(err => {
                console.error('❌ [FORM] Error lors de l\'enregistrement de l\'article :', err);
                ispagAlert(ispagT('Error while saving'));
                resetButtons(submitBtn, cancelBtn, originalBtnHtml);
                $articleList.removeClass('is-loading');
            });
    });
});

// =============================================
// 4. FONCTIONS POUR LES MODALES "VOIR" ET "ÉDITER"
// =============================================

/**
 * Attache les événements pour les boutons "Voir" (View).
 */
function attachViewModalEvents() {
    // console.log("👁️ [UTIL] Attachement des événements 'Voir'...");

    // Supprimer les anciens écouteurs pour éviter les doublons
    document.querySelectorAll('.ispag-btn-view').forEach(btn => {
        btn.removeEventListener("click", handleViewClick);
        btn.addEventListener("click", handleViewClick);
    });

    /**
     * Gère le clic sur un bouton "Voir".
     */
    function handleViewClick(e) {
        const articleId = e.currentTarget.dataset.articleId;
        const source = $(this).data('source') == 'purchase' ? "purchase" : "project";
        const $btn = $(e.currentTarget);
        const originalHtml = $btn.html();

        // console.log(`👁️ [BUTTON] Clic sur 'Voir' pour l'article ${articleId}. Loading...`);

        // Activer le spinner sur le bouton
        $btn.prop('disabled', true)
           .html('<span class="dashicons dashicons-update spin"></span>')
           .css('opacity', '0.5');

        fetch(ajaxurl, {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: new URLSearchParams({
                action: 'ispag_load_article_modal',
                article_id: articleId,
                source: source,
                frame: ispagArticleFrame()
            })
        })
        .then(res => res.json()) // 👈 On attend du JSON maintenant, plus du texte brut
        .then(response => {
            if (response.success) {
                // console.log(`✅ [BUTTON] Modal 'Voir' chargée pour l'article ${articleId}.`);
// console.log(response.data);
                
                // 1. On injecte le Body dans le conteneur principal
                document.getElementById("ispag-modal-body").innerHTML = response.data.body;
                
                // 2. On injecte le Header au bon endroit (adapte le sélecteur si besoin)
                const headerContent = document.querySelector('#ispag-modal-product #ispag-modal-header-content');

                if (headerContent) {
                    headerContent.innerHTML = response.data.header;
                } else {
                    console.error("Élément #ispag-modal-header-content introuvable dans le DOM.");
                }
                $('#ispag-modal-product .ispag-modal-footer').html(response.data.btn || '');
                // const headerContainer = document.querySelector(".ispag-modal-header ");
                // if (headerContainer) {
                //     headerContainer.innerHTML = response.data.header;
                // }

                $('body').addClass('modal-open');
                modal.style.display = "block";
            } else {
                console.error("Error lors du chargement :", response.data ? response.data.message : ispagT("Unknown error"));
            }
        })
        .catch(error => {
            console.error(`❌ [BUTTON] Error lors du chargement de la modal 'Voir' :`, error);
            ispagAlert(ispagT('Error while loading the modal.'));
        })
        .finally(() => {

            $btn.prop('disabled', false).html(originalHtml).css('opacity', '1');
            // // Réactiver le bouton natif (e.currentTarget)
            // e.currentTarget.innerHTML = originalHtml; // 👈 Utiliser originalHtml natif
            // e.currentTarget.style.pointerEvents = 'auto';

            // // Réactiver aussi la référence jQuery ($btn) si elle existe
            // if ($btn.length) {
            //     $btn.html(originalHtml)
            //        .prop('pointerEvents', 'auto');
            // }
        });
    }
}

/**
 * Attache les événements pour les boutons "Éditer" (Edit).
 */
function attachEditModalEvents() {
    // console.log("✏️ [UTIL] Attachement des événements 'Éditer'...");

    // Supprimer les anciens écouteurs pour éviter les doublons
    $('.ispag-btn-edit').off('click').on('click', async function (e) {
        e.preventDefault();
        const articleId = $(this).data('article-id');
        const dealId = $(this).data('deal-id');
        const source = $(this).data('source') == 'purchase' ? "purchase" : "project";
        const $btn = $(this);
        const originalHtml = $btn.html();

// console.log('Start editing article for deal : ' + dealId);

// console.log(`✏️ [BUTTON] Clic sur 'Éditer' pour l'article ${articleId} Source ${source}. Loading...`);

        // Spinner immédiat : le clic est confirmé tout de suite, même si les restrictions ne sont pas encore chargées
        $btn.prop('disabled', true)
           .html('<span class="dashicons dashicons-update spin"></span>')
           .css('opacity', '0.5');

        // Restrictions de conception (si nécessaire) : chargées EN PARALLÈLE de la requête du formulaire
        const restrictionsReady = (async function () {
            if (typeof isDataLoaded !== 'undefined' && !isDataLoaded && typeof setIspagTankRestrictionsValue === 'function') {
                try {
                    await setIspagTankRestrictionsValue();
                    await new Promise((resolve) => {
                        if (isDataLoaded) { resolve(); } else { jQuery(document).one('ispag:restrictions_loaded', resolve); }
                    });
                } catch (error) {
                    console.error("❌ [BUTTON] Error lors du chargement des restrictions :", error);
                }
            }
        })();

        // Charger le formulaire d'édition via AJAX
        $.ajax({
            url: ajaxurl,
            method: 'POST',
            dataType: 'json', // 👈 On indique explicitement à jQuery qu'on attend du JSON
            data: {
                action: 'ispag_load_article_edit_modal',
                article_id: articleId,
                source: source,
                frame: ispagArticleFrame()
            },
            success: async function (response) {
                await restrictionsReady;
                if (response.success) {
                    // console.log(`✅ [BUTTON] Modal 'Éditer' chargée pour l'article ${articleId}. data : ${response.data}`);
                    

                    // 1. Insérer le HTML du Body (le formulaire)
                    $('#ispag-modal-body').html(response.data.body);
                    $('#ispag-modal-header-content').html(response.data.header);
                    $('#ispag-modal-product .ispag-modal-footer').html(response.data.btn);

                    // 2. Insérer le HTML du Header (dans le h2 de la modal)
                    const headerContainer = document.querySelector(".ispag-modal-header h2");
                    if (headerContainer && String(response.data.header).indexOf('ispag-av-header') === -1) {   // trame commune : l'en-tête est déjà complet
                        headerContainer.innerHTML = response.data.header;
                    }

                    // Sélection jQuery du formulaire
                    const $form = $('#ispag-edit-article-form'); // ou $('.ispag-edit-article-form') si c'est une classe
                    
                    if ($form.length) {
                        // Mettre à jour à la fois l'attribut HTML et la mémoire jQuery :
                        $form.attr('data-deal-id', dealId)
                            .data('deal-id', dealId);
                            
                        
// console.log("✅ data-deal-id appliqué au formulaire :", $form.data('deal-id'));
                    } else {
                        console.warn("⚠️ Formulaire #ispag-edit-article-form introuvable dans le DOM.");
                    }
                    
                    $('body').addClass('modal-open');
                    modal.style.display = "block";

                    const $scrollContainer = $('.ispag-modal-body-scroll');
                    if ($scrollContainer.length) {
                        $scrollContainer.scrollTop(0);
                    }

                    $(document).trigger('ispag_tank_modal_loaded');

                    // Initialiser les champs dynamiques (diamètres, etc.)
                    const $matSel = $('#tank-material');
                    const $diamSel = $('#tank-diameter');

                    if ($matSel.length > 0) {
                        const materialId = $matSel.find(':selected').data('id') || $matSel.val();
                        const currentDiamValue = $diamSel.val();

                        // Mettre à jour les diamètres après un délai
                        setTimeout(async () => {
                            if (typeof updateDiameterDatalistByMaterial === 'function') {
                                await updateDiameterDatalistByMaterial(materialId);
                            }
                        }, 50);

                        // Initialiser le Transport Checker après un délai
                        setTimeout(() => {
                            if (typeof initializeTransportCheckerForModal === 'function') {
                                initializeTransportCheckerForModal();
                            }
                        }, 100);
                    }

                    // Réattacher les événements pour les champs dynamiques
                    attachEditModalEvents();
                    bindStandardTitleListener();

                    // Initialiser les valeurs par défaut du type de réservoir
                    const initTypId = $('#tank-typ option:selected').data('id');
                    if (initTypId && typeof updateTankDefaults === 'function') {
                        updateTankDefaults(initTypId);
                    }

                    // 👇 Émettre l'événement modal_loaded après que tout soit prêt
                    setTimeout(() => {
// console.log('[MODAL] Événement modal_loaded déclenché.');
                        document.dispatchEvent(new CustomEvent('modal_loaded'));
                    }, 500); // Délai pour laisser le temps aux scripts tiers
                } else {
                    console.error("❌ Error de données :", response.data ? response.data.message : ispagT("Données incorrectes"));
                    ispagAlert(ispagT('Error while loading data.'));
                }
            },
            error: function (xhr, status, error) {
                console.error(`❌ [BUTTON] Error lors du chargement du formulaire d'édition :`, error);
                ispagAlert(ispagT('Error while loading the form.'));
            },
            complete: function () {
                // Réinitialiser le bouton
                $btn.prop('disabled', false).html(originalHtml).css('opacity', '1');
            }
        });
    });
}

/**
 * Remplace l'image de la fenêtre d'article : <img> si une URL est donnée, sinon l'icône neutre (comme image_html côté PHP).
 */
function ispagSetModalImage(url) {
    const wrapper = document.querySelector('#modal_img .image-wrapper');
    if (!wrapper) return;
    const icon = '<span class="dashicons dashicons-format-image ispag-image-fallback" style="font-size:50px;width:auto;height:auto;color:#ccc;"></span>';
    url = String(url || '').replace('../../', '').trim();
    if (!url || /\/placeholder\.webp(\?.*)?$/i.test(url)) { wrapper.innerHTML = icon; return; }
    const img = document.createElement('img');
    img.src = url;
    img.alt = 'image';
    img.className = 'responsive-svg';
    img.onerror = function () { this.onerror = null; this.outerHTML = icon; };
    wrapper.innerHTML = '';
    wrapper.appendChild(img);
}

/**
 * Attache un écouteur pour les titres standards (sélection d'un article standard).
 */
function bindStandardTitleListener() {
    // console.log("📌 [UTIL] Attachement de l'écouteur pour les titres standards...");

    const titleInput = document.getElementById('article-title');
    if (!titleInput) {
        // console.warn("⚠️ [UTIL] Champ 'article-title' non trouvé.");
        return;
    }

    titleInput.addEventListener('change', () => {
        const selectedTitle = titleInput.value.trim();
        const articleType = titleInput.dataset.type;
        const options = document.querySelectorAll('#standard-titles option');
        const matchedOption = Array.from(options).find(opt => opt.value === selectedTitle);
        const articleId = matchedOption ? matchedOption.dataset.id : '';

        // console.log(`📌 [UTIL] Titre sélectionné : '${selectedTitle}', type : ${articleType}, articleId : ${articleId}`);

        if (!selectedTitle || !articleType || !articleId) return;

        fetch(ajaxurl, {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: new URLSearchParams({
                action: 'ispag_get_standard_article_info',
                id: articleId,
                type: articleType
            })
        })
        .then(res => res.json())
        .then(data => {
            if (data.success) {
                // console.log(`✅ [UTIL] Informations de l'article standard chargées pour l'ID ${articleId}.`);
                const article = data.data['article'];

                // Remplir les champs avec les données de l'article standard
                const descriptionField = document.querySelector('[name="description"]');
                const salesPriceField = document.querySelector('[name="sales_price"]');
                const idArticleStandardField = document.querySelector('[name="IdArticleStandard"]');

                if (descriptionField) descriptionField.value = article['description_ispag'] || '';
                if (salesPriceField) salesPriceField.value = article['sales_price'] || '';
                if (idArticleStandardField) idArticleStandardField.value = article['Id_article_standard'] || '';

                ispagArticleFieldsSet();

                // Photo de l'article standard dans la fenêtre (cuves et échangeurs gardent leur image calculée)
                if (['1', '5', '500'].indexOf(String(articleType)) === -1) ispagSetModalImage(article['image'] || '');

                // Mettre à jour la liste des fournisseurs
                const supplierField = document.querySelector('[name="supplier"]');
                const supplierList = document.getElementById('supplier-list');
                if (supplierField && supplierList) {
                    supplierList.innerHTML = '';
                    if (Array.isArray(article.suppliers)) {
                        article.suppliers.forEach(supplier => {
                            const option = document.createElement('option');
                            option.value = supplier;
                            supplierList.appendChild(option);
                        });
                        // Un seul fournisseur : celui-là ; plusieurs : le premier de la liste
                        if (article.suppliers.length >= 1) {
                            supplierField.value = article.suppliers[0];
                        }
                    }
                }
            } else if (data.error) {
                console.error("❌ [UTIL] Error lors de la récupération des informations de l'article standard :", data.error);
                ispagAlert(data.error);
            }
        })
        .catch(error => {
            console.error("❌ [UTIL] Network error ou serveur lors de la récupération des informations de l'article standard :", error);
            ispagAlert(ispagT('Network or server error.'));
        });
    });
}

// =============================================
// 5. GESTION DES BOUTONS SPÉCIFIQUES (Supprimer, Dupliquer, Convertir)
// =============================================

// --- Bouton "Supprimer" ---
$(document).on('click', '.ispag-btn-delete', async function () {
    const $button   = $(this);
    const $article  = $button.closest('.ispag-article');
    const source    = $button.attr('data-source') ?? '';
    const articleId = $(this).data('article-id');

    // console.log(`🗑️ [BUTTON] Clic sur 'Supprimer' pour l'article ${articleId}. Demande de confirmation...`);

    const confirmed = await ispagConfirm(
        $button.attr('data-confirm') || (ispag_texts.confirm_delete_article + ' ?'),
        {
            labelOk: ispag_texts.delete,
            labelCancel: ispag_texts.cancel,
            danger: true,
        }
    );

    if (!confirmed) {
// console.log("❌ [BUTTON] Suppression annulée par l'utilisateur.");
        return;
    }

    $article.addClass('is-loading');
// console.log(`🔄 [BUTTON] Envoi de la requête de suppression pour l'article ${articleId} - ${source}...`);

    const sendDelete = (confirmOrder) => $.post(ajaxurl, {
        action: 'ispag_delete_article',
        article_id: articleId,
        danger: true,
        source: source,
        confirm_order: confirmOrder ? 1 : 0,
        _ajax_nonce: ispag_texts.nonce
    });

    sendDelete(false)
    .then(async response => {
        // Article d'une commande : seul l'admin peut le supprimer, après avoir lu l'explication
        if (!response.success && response.data && response.data.needs_order_confirm) {
            if (!(await ispagConfirm(response.data.message, { labelOk: ispag_texts.delete, labelCancel: ispag_texts.cancel, danger: true, text: true }))) {
                $article.removeClass('is-loading');
                return null;
            }
            return sendDelete(true);
        }
        return response;
    })
    .done(response => {
        if (!response) return;
        if (response.success) {
            // console.log(`✅ [BUTTON] Article ${articleId} supprimé avec succès.`);
            $article.remove();
            if (response.data && response.data.reload) reloadArticleList();   // lignes supprimées avec l'article
        } else {
            console.error(`❌ [BUTTON] Error while deleting de l'article ${articleId} :`, response.data.message);
            ispagAlert(response.data.message || 'Error while deleting');
            $article.removeClass('is-loading');
        }
    })
    .fail((xhr) => {
        console.error(`❌ [BUTTON] Server error lors de la suppression de l'article ${articleId}.`);
        ispagAlert((xhr && xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message) || ispagT('Server error'));
        $article.removeClass('is-loading');
    });
});

// --- Bouton "Dupliquer" ---
document.addEventListener('click', async function (e) {
    const btn = e.target.closest('.ispag-btn-copy');
    if (!btn) return;

    const articleId = btn.dataset.articleId;
    if (!articleId) return;

    // console.log(`📋 [BUTTON] Clic sur 'Dupliquer' pour l'article ${articleId}. Demande de confirmation...`);

    const confirmed = await ispagConfirm(
        ispag_texts.would_you_copy + ' ?',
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

    // showSpinner();
    // console.log(`🔄 [BUTTON] Envoi de la requête de duplication pour l'article ${articleId}...`);

    fetch(ispag_texts.ajax_url, {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: new URLSearchParams({
            action: 'ispag_duplicate_article',
            article_id: articleId,
            _ajax_nonce: ispag_texts.nonce
        })
    })
    .then(res => res.json())
    .then(data => {
        if (data.success) {
            // console.log(`✅ [BUTTON] Article ${articleId} dupliqué avec succès. Rechargement de la liste...`);
            reloadArticleList();
        } else {
            console.error(`❌ [BUTTON] Error while duplicating :`, data.data);
            ispagAlert(ispagT('Error: ') + data.data);
        }
    })
    .catch(error => {
        console.error('❌ [BUTTON] Error lors de la requête de duplication:', error);
        ispagAlert(ispagT('A connection error occurred.'));
    })
    .finally(() => {
        hideSpinner();
    });
});
// --- Délégation d'événement pour le bouton "Convertir en commande" (injecté dynamiquement) ---
document.addEventListener("click", async function (e) {
    const convertBtn = e.target.closest("#convert-to-project");
    if (!convertBtn) return; // Si le clic ne provient pas du bouton, on ignore

    const deal_id = convertBtn.dataset.id;

    const numCommandeEl = document.querySelector('.ispag-inline-edit[data-name="NumCommande"]');
    const customerOrderIdEl = document.querySelector('.ispag-inline-edit[data-name="customer_order_id"]');
    const valNumCommande = numCommandeEl ? numCommandeEl.dataset.value.trim() : "";
    const valCustomerOrder = customerOrderIdEl ? customerOrderIdEl.dataset.value.trim() : "";

    if (valNumCommande === "" || valCustomerOrder === "") {
        console.warn("⚠️ [BUTTON] Numéro de commande ISPAG ou référence client manquante.");
        ispagAlert("⚠️ " + ispag_texts.need_order_number);
        if (valNumCommande === "") {
            if (numCommandeEl) numCommandeEl.click();
        } else {
            if (customerOrderIdEl) customerOrderIdEl.click();
        }
        return;
    }

    // Articles à signaler : sans demande d'achat, ou à prix 0. Rien n'est modifié avant la dernière confirmation.
    convertBtn.disabled = true;
    let check;
    const accepted = {};
    try {
        check = await postConversion(deal_id, { check_only: 1 });
        if (check.variants.length) {
            const keep = await askVariants(check.variants);
            if (keep === null) return;
            accepted.seen_variants = check.variants.map(a => a.id).join(',');
            accepted.keep_variants = keep.join(',');
            // Le choix change les articles à signaler
            if (keep.length) check = await postConversion(deal_id, { check_only: 1, keep_variants: accepted.keep_variants });
        }
    } catch (error) {
        console.error("🔥 [CONVERSION] Check failed :", error);
        ispagAlert(ispagT("Error: ") + error.message);
        return;
    } finally {
        convertBtn.disabled = false;
    }

    if (check.purchase.length) {
        const ok = await ispagConfirm(conversionMessage(ispag_texts.convert_missing_requests, check.purchase), {
            labelOk: ispag_texts.convert_generate,
            labelCancel: ispag_texts.no,
            danger: true,
        });
        if (ok !== true) return;
        accepted.accept_purchase = check.purchase.map(a => a.id).join(',');
    }
    if (check.insulation.length) {
        const ok = await ispagConfirm(conversionMessage(ispag_texts.convert_insulation, check.insulation), {
            labelOk: ispag_texts.convert_anyway,
            labelCancel: ispag_texts.cancel,
            danger: true,
        });
        if (ok !== true) return;
        accepted.accept_insulation = check.insulation.map(a => a.id).join(',');
    }
    if (check.zero.length) {
        const ok = await ispagConfirm(conversionMessage(ispag_texts.convert_zero_price, check.zero), {
            labelOk: ispag_texts.convert_anyway,
            labelCancel: ispag_texts.cancel,
            danger: true,
        });
        if (ok !== true) return;
        accepted.accept_zero = check.zero.map(a => a.id).join(',');
    }
    // Rien à signaler : confirmation habituelle
    if (!check.purchase.length && !check.insulation.length && !check.zero.length) {
        const ok = await ispagConfirm(ispag_texts.would_you_convert, {
            labelOk: ispag_texts.convert,
            labelCancel: ispag_texts.cancel,
            danger: true,
        });
        if (ok !== true) return;
    }

    executeConversion(deal_id, accepted);
});

/** Cases à cocher des variantes, aucune cochée d'avance : elles ne sont pas dans le total de l'offre. Renvoie les Id retenus, null si annulé. */
async function askVariants(variants) {
    const esc = t => jQuery('<i>').text(t).html();
    const lines = variants.map(a =>
        '<label style="display:flex;gap:8px;align-items:flex-start;margin:6px 0;cursor:pointer"><input type="checkbox" class="ispag-convert-variant" value="' + a.id + '" style="margin-top:4px">'
        + '<span>' + esc(a.title) + (a.group ? ' (' + esc(a.group) + ')' : '') + '</span></label>').join('');
    const answer = ispagConfirm('<strong>' + esc(ispag_texts.convert_variants) + '</strong><br>' + esc(ispag_texts.convert_variants_note)
        + '<span style="display:block;margin-top:12px;max-height:40vh;overflow:auto;text-align:left;font-size:14px">' + lines + '</span>', {
        labelOk: ispag_texts.confirm,
        labelCancel: ispag_texts.cancel,
        danger: true,
    });
    const boxes = Array.from(document.querySelectorAll('.ispag-convert-variant'));
    if (await answer !== true) return null;
    return boxes.filter(b => b.checked).map(b => b.value);
}

/** Question suivie de la liste des articles concernés (HTML pour ispagConfirm). */
function conversionMessage(question, articles) {
    const esc = t => jQuery('<i>').text(t).html();
    const max = 12;
    const lines = articles.slice(0, max).map(a =>
        '• ' + esc(a.title) + (a.group ? ' (' + esc(a.group) + ')' : ''));
    if (articles.length > max) lines.push(esc(ispag_texts.convert_and_others.replace('%d', articles.length - max)));
    return esc(question) + '<span style="display:block;margin-top:12px;max-height:40vh;overflow:auto;text-align:left;font-size:14px">' + lines.join('<br>') + '</span>';
}

/** Appel serveur de la transformation ; rejette avec le message du serveur en cas de refus. */
function postConversion(deal_id, params) {
    return fetch(ispagVars.ajaxurl, {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: new URLSearchParams({ action: 'ispag_convert_to_project', id: deal_id, ...params })
    })
    .then(res => res.json())
    .then(response => {
        if (!response.success) throw new Error((response.data && response.data.message) || response.data || '');
        return response.data;
    });
}

/**
 * Exécute la conversion d'une offre en commande, avec les articles signalés que la personne a acceptés.
 */
function executeConversion(deal_id, accepted) {
    const btn = document.getElementById("convert-to-project");
    if (!btn) return;

    const originalHtml = btn.innerHTML;
    btn.innerHTML = "🔄 " + ispag_texts.converting + "...";
    btn.disabled = true;

    postConversion(deal_id, accepted)
    .then(() => {
        const url = new URL(window.location);
        url.searchParams.delete("qotation");
        window.location.href = url.toString();
    })
    .catch(error => {
        console.error("❌ [CONVERSION] Error :", error);
        ispagAlert(ispagT("Error: ") + error.message);
        btn.innerHTML = originalHtml;
        btn.disabled = false;
    });
}


jQuery(document).on('click', '.ispag-delete-project-btn', async function () {
    const dealId = jQuery(this).data('deal-id');

    // console.log(`🗑️ [PROJECT] Clic sur 'Supprimer le projet' pour le deal ${dealId}. Demande de confirmation...`);

    const confirmed = await ispagConfirm(ispag_texts.txt_delete_project + ' ?', {
        labelOk: ispag_texts.delete,
        labelCancel: ispag_texts.cancel,
        danger: true,
    });

    if (!confirmed) {
        // console.log("❌ [PROJECT] Suppression annulée par l'utilisateur.");
        return;
    }

    // console.log(`🔄 [PROJECT] Envoi de la requête de suppression pour le deal ${dealId}...`);

    jQuery.ajax({
        url: ajaxurl,
        type: 'POST',
        data: { action: 'ispag_delete_project', deal_id: dealId },
        success: function (response) {
            // console.log(`✅ [PROJECT] Projet ${dealId} supprimé avec succès.`);
            ispagAlert(response.data.message || 'Project deleted');
            window.close();
        },
        error: function () {
            console.error(`❌ [PROJECT] Error while deleting du projet ${dealId}.`);
            ispagAlert(ispag_texts.txt_error_deleting_project + ".");
        }
    });
});

// const addArticleBtn = document.getElementById('ispag-add-article');
// if (addArticleBtn) {
//     addArticleBtn.addEventListener('click', function () {
//         const source = this.dataset.source;
//         const dealId = this.dataset.dealId;
//         const tankConfigurator = this.dataset.tankConfigurator;
//         let cardTitel = $(this).attr('data-card-titel') ?? '';
//         const typeId = $(this).attr('data-id') ?? 0;
//         const poid = this.dataset.poid;
//         const projectDiscount = $('.project_discount .stat-value').text().replace('%', '').trim();

//         const originalHtml = this.innerHTML;
//         this.innerHTML = '<span class="dashicons dashicons-update spin"></span> Loading...';
//         this.disabled = true;

//         let action;

// // console.log(tankConfigurator);

//         if(tankConfigurator){
//             action = 'ispag_select_tank_type';
//         }
//         else{
//             cardTitel = ispag_texts.new_article;
//             action = 'ispag_open_new_article_modal';
//         }

// // console.log(action);

//         fetch(ajaxurl, {
//             method: 'POST',
//             headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
//             body: new URLSearchParams({ action: action })
//         })
//         .then(res => res.text())
//         .then(html => {
            
//             document.getElementById("ispag-modal-body").innerHTML = html;
//             document.getElementById("ispag-modal-header-content").innerHTML = '';

//             $('#ispag-product-modal-content h2')
//                 .text(cardTitel)               // Modifie le texte
//                 .attr('data-id', typeId);     // Ajoute l'attribut data-id avec la valeur de typeId


//             $('body').addClass('modal-open');
//             modal.style.display = "block";
//         })
//         .catch(error => {
//             console.error("Error lors du chargement :", error);
//             ispagAlert("An error occurred while loading.");
//         })
//         .finally(() => {
//             // Réactiver le bouton et restaurer son contenu original
//             this.innerHTML = originalHtml;
//             this.disabled = false;
//         });
//     });
// } else {
//     console.warn("⚠️ [BUTTON] Bouton 'Ajouter un article' non trouvé.");
// }
// On écoute les clics sur l'ensemble du document (ou sur un conteneur parent fixe)
document.addEventListener('click', function (event) {
    // On vérifie si l'élément cliqué ou l'un de ses parents est notre bouton
    const addArticleBtn = event.target.closest('#ispag-add-article');
    
    if (!addArticleBtn) return; // Si ce n'est pas notre bouton, on ne fait rien

    const source = addArticleBtn.dataset.source;
    const dealId = addArticleBtn.dataset.dealId;
    const tankConfigurator = addArticleBtn.dataset.tankConfigurator;
    let cardTitel = $(addArticleBtn).attr('data-card-titel') ?? '';
    const typeId = $(addArticleBtn).attr('data-id') ?? 0;
    const poid = addArticleBtn.dataset.poid;
    const projectDiscount = $('.project_discount .stat-value').text().replace('%', '').trim();

    const originalHtml = addArticleBtn.innerHTML;
    addArticleBtn.innerHTML = '<span class="dashicons dashicons-update spin"></span> Loading...';
    addArticleBtn.disabled = true;

    let action;

    if (tankConfigurator) {
        action = 'ispag_select_tank_type';
    } else {
        cardTitel = ispag_texts.new_article;
        action = 'ispag_open_new_article_modal';
    }

    fetch(ajaxurl, {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: new URLSearchParams({ action: action })
    })
    .then(res => res.text())
    .then(html => {
        document.getElementById("ispag-modal-body").innerHTML = html;
        document.getElementById("ispag-modal-header-content").innerHTML = '';
        // Sélection du type : pas de bouton de formulaire (ceux d'une édition précédente sont retirés)
        $('#ispag-modal-product .ispag-modal-footer').empty();

        $('#ispag-product-modal-content h2')
            .text(cardTitel)
            .attr('data-id', typeId);

        $('body').addClass('modal-open');
        modal.style.display = "block";
    })
    .catch(error => {
        console.error("Error lors du chargement :", error);
        ispagAlert(ispagT("An error occurred while loading."));
    })
    .finally(() => {
        // Réactiver le bouton et restaurer son contenu original
        addArticleBtn.innerHTML = originalHtml;
        addArticleBtn.disabled = false;
    });
});
// =============================================
// ÉCOUTEUR UNIQUE POUR TOUS LES .ispag-type-card (DÉLÉGATION)
// =============================================
// Premier temps : une carte « Sous-familles » ouvre le choix de la sous-famille (second temps) ; « Retour » revient aux types
$(document).on('click', '.ispag-type-card[data-group]', function() {
    const $sub = $('.ispag-type-sub[data-parent="' + $(this).attr('data-group') + '"]');
    if (!$sub.length) return;
    $('#ispag-product-modal-content .ispag-type-step1').hide();
    $sub.show();
    const m = document.getElementById('ispag-product-modal-content');
    if (m) m.scrollTop = 0;
});
$(document).on('click', '.ispag-type-back', function() {
    $('.ispag-type-sub').hide();
    $('#ispag-product-modal-content .ispag-type-step1').show();
});
// =============================================
// Étape « Article standard / Configuration manuelle » (projets et offres, hors réservoirs sur mesure)
// =============================================
function openStandardPicker($card, typeId, typeLabel, source) {
    const $container = $('#new-article-form-container');
    // En cas de doute (pas de conteneur, erreur, étape sans objet) : le parcours habituel continue, la création n'est jamais bloquée
    const fallback = () => { $card.removeClass('is-loading').data('skipPicker', true).trigger('click'); };
    if (!$container.length) { fallback(); return; }

    $card.addClass('is-loading');
    fetch(ajaxurl, {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: new URLSearchParams({ action: 'ispag_standard_picker', type_id: typeId, type_label: typeLabel || '', source: source })
    })
    .then(res => res.json())
    .then(res => {
        if (!res || !res.success || !res.data || !res.data.count || !res.data.html) { fallback(); return; }
        $card.removeClass('is-loading');
        const $hidden = $('#ispag-product-modal-content .ispag-type-grid:visible, #ispag-product-modal-content .ispag-modal-subtitle:visible, #ispag-product-modal-content .ispag-type-back:visible');
        $hidden.hide();
        $container.data('pickerHidden', $hidden).data('pickerCard', $card).html(res.data.html);
        const m = document.getElementById('ispag-product-modal-content');
        if (m) m.scrollTop = 0;
        $container.find('.ispag-picker-search').trigger('focus');
    })
    .catch(() => fallback());
}
$(document).on('click', '.ispag-picker-card, .ispag-picker-manual', function() {
    const $card = $('#new-article-form-container').data('pickerCard');
    if (!$card || !$card.length) return;
    $card.data('skipPicker', true);
    if ($(this).is('.ispag-picker-card')) {
        $card.data('prefillArticle', { id: $(this).attr('data-id'), title: $(this).attr('data-title') });
    }
    $card.trigger('click');
});
$(document).on('click', '.ispag-picker-back', function() {
    const $c = $('#new-article-form-container');
    const $hidden = $c.data('pickerHidden');
    $c.empty().removeData('pickerHidden').removeData('pickerCard');
    if ($hidden && $hidden.length) $hidden.show();
    $('.ispag-type-card').removeClass('selected');
});
$(document).on('input', '.ispag-picker-search', function() {
    const norm = v => String(v || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().trim();
    const q = norm($(this).val());
    const $cards = $(this).closest('.ispag-picker-frame').find('.ispag-picker-card');
    let shown = 0;
    $cards.each(function() {
        const ok = !q || norm($(this).attr('data-search')).indexOf(q) !== -1;
        this.hidden = !ok;
        if (ok) shown++;
    });
    $(this).closest('.ispag-picker-frame').find('.ispag-picker-empty').prop('hidden', shown > 0);
});
$(document).on('click', '.ispag-type-card', function() {
    if ($(this).is('[data-group]')) return;
    const $typeCard = $(this);
    const skipPicker = $typeCard.data('skipPicker');
    const prefillArticle = $typeCard.data('prefillArticle');
    $typeCard.removeData('skipPicker').removeData('prefillArticle');
    const typeId = $(this).attr('data-id');
    const cardTitel = $(this).attr('data-card-titel');
    const selectorType = $(this).attr('data-selector-type');
    const projectDiscount = $('.project_discount .stat-value').text().replace('%', '').trim();
    
    const isAdmin = $(this).data('is-admin');
    // const isAdmin = false;

    if (!typeId) return;

    let action;
    // if (isAdmin && typeId == 1 && selectorType == 'product_type') {
    //     action = 'ispag_select_tank_type';
    // } else 
        if (isAdmin && selectorType == 'tank_type') {
        action = 'ispag_tank_conception';
    } else {
        action = 'ispag_load_article_create_modal';
    }

// console.log(isAdmin);
// console.log(typeId);
// console.log(selectorType);
// console.log(action);

    // Retirer la classe 'selected' de toutes les cartes
    $('.ispag-type-card').removeClass('selected');
    $(this).addClass('selected');

    // Récupérer dealId et poid depuis le bouton "Ajouter un article"
    const addArticleBtn = document.getElementById('ispag-add-article');
    const dealId = addArticleBtn ? addArticleBtn.dataset.dealId : '';
    const poid = addArticleBtn ? addArticleBtn.dataset.poid : '';
    const source = ispagIsPurchasePage() ? "purchase" : "project";
    
    // Projet / offre, type standard : d'abord le choix « article standard » ou « configuration manuelle »
    if (action === 'ispag_load_article_create_modal' && source === 'project' && !skipPicker) {
        openStandardPicker($typeCard, typeId, cardTitel, source);
        return;
    }


    fetch(ajaxurl, {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: new URLSearchParams({
            action: action,
            type_id: typeId,
            deal_id: dealId || '',
            poid: poid || '',
            source: source,
            frame: ispagArticleFrame()
        })
    })
    .then(res => res.json()) // 👈 On récupère du JSON
    .then(response => {
        if (!response.success) {
            console.error("Server error");
            return;
        }
// console.log(response.data);
        const { header, body, buttons } = response.data; // 👈 On extrait les éléments

        

        // On simplifie les sélecteurs (sans les ">" trop stricts)
        const $elementsToFade = $('#ispag-product-modal-content .ispag-type-grid:visible, #ispag-product-modal-content .ispag-modal-subtitle:visible, #ispag-product-modal-content .ispag-type-back:visible');

        // On définit la fonction qui injecte le HTML et configure la modale
        const updateModalContent = () => {
            const fullHeader = String(header).indexOf('ispag-av-header') !== -1;   // trame commune : en-tête complet, pas seulement un titre
            if (fullHeader) $('#ispag-modal-header-content').html(header);
            $('.ispag-modal-header h2')
                .html(function (i, html) { return fullHeader ? html : header; })             // Modifie le texte
                .attr('data-id', typeId);     // Ajoute l'attribut data-id avec la valeur de typeId

            const container = document.getElementById("new-article-form-container");
            if (container) {
                container.innerHTML = body;
                container.scrollIntoView({ behavior: 'smooth', block: 'start' });
            }

            // On reporte le rabais du projet
            const discountInput = document.querySelector('[name="discount"]');
            discountInput && (discountInput.value = projectDiscount || 0);
            ispagArticleFieldsSet();

            console.log(buttons);
            console.log('remove footer');
            $('#ispag-modal-product .ispag-modal-footer').remove();
            // Créer et ajouter le footer à la fin de .ispag-modal-content
            const modalFooter = $('<div>', {
                class: 'ispag-modal-footer',
                html: buttons
            });
            console.log('NEW footer');
            console.log(buttons);

            $('#ispag-modal-product .ispag-modal-content').append(modalFooter);

            // 👇 Déclencher l'événement pour initialiser les champs
            if (action == 'ispag_tank_conception') {
                // Supprimer un éventuel footer existant
                $('#ispag-modal-product .ispag-modal-footer').remove();

                $('#tank-typ').val(typeId);

                // Créer le footer
                const footer = $('<div>', {
                    class: 'ispag-modal-footer',
                    style: 'margin-top: 20px; display: flex; justify-content: space-between; padding: 15px; border-top: 1px solid #eee;'
                });

                // Bouton "Previous"
                const previousBtn = $('<div>', {
                    class: 'ispag-type-card ',
                    'data-id': '1',
                    'data-card-titel': 'Custom tank',
                    'data-selector-type': 'product_type',
                    'data-is-admin': '1',
                    style: 'cursor: pointer; flex: 1; margin-right: 10px;',
                    html: `<span class="ispag-type-label">${ispag_texts.previous || 'Previous'}</span>`
                });

                // Bouton "Valid"
                const validBtn = $('<button>', {
                    class: 'ispag-btn ispag-btn-primary',
                    style: 'flex: 1;',
                    text: ispag_texts.valid || 'Valid'
                }).on('click', function() {
                    // console.log('✅ [BUTTON] Bouton "Valider" cliqué pour le type ID:', typeId);

                    const form = $('#tank-conception-fields');
                    const dealId = getUrlParam('deal_id');
                    const poid = getUrlParam('poid');
                    const formData = new URLSearchParams(form.serialize());
                    const is_purchase = poid ? 'true' : 'false';
                    const articleId = form.data('article-id') ?? 0;
                    const $articleList = getArticleListContainer();

                    if (dealId) formData.append('deal_id', dealId);
                    if (poid) formData.append('poid', poid);

                    const payload = { action: 'ispag_save_article', article_id: articleId || 0 };
                    for (const [key, value] of formData.entries()) {
                        payload[key] = value;
                    }

                    if (form[0]._changeNotes && form[0]._changeNotes.length > 0) {
                        payload['change_notes'] = JSON.stringify(form[0]._changeNotes);
                    }
                    payload['type'] = 1;

                    
// console.log(payload);

                    $articleList.addClass('is-loading');

                    $.post(ajaxurl, payload)
                        .done(response => {
                            if (!response || !response.success || !response.data) {
                                console.error("❌ Réponse serveur invalide ou manquante :", response);
                                ispagAlert(ispagT("Error: Invalid server response."));
                                return;
                            }

                            const finalArticleId = articleId || response.data.article_id;
                            if (!finalArticleId) {
                                console.error("❌ article_id manquant dans la réponse :", response);
                                ispagAlert(ispagT("Error: Missing article ID."));
                                return;
                            }
                            // console.log(`✅ [FORM] Article ${finalArticleId} enregistré avec succès.`);

                            saveTankData(finalArticleId, is_purchase)
                                .done(() => {
                                    if (articleId) {
// console.log("[DEBUG] Affiche formulaire isolation");
                                        renderInsulationForm(articleId);
                                    } else {
                                        // console.log("🔄 [FORM] Rechargement de la liste des articles (nouvel article).");
                                        reloadArticleList();
                                        $articleList.removeClass('is-loading');
                                    }

                                    form[0]._changeNotes = [];
                                })
                                .fail(err => {
                                    console.error('❌ [FORM] Error while saving des données du réservoir :', err);
                                    ispagAlert(ispagT('Error while saving the technical data') + (err && err.message ? ' : ' + err.message : ''));
                                    resetButtons(submitBtn, cancelBtn, originalBtnHtml);
                                    $articleList.removeClass('is-loading');
                                });
                        })
                        .fail(err => {
                            console.error('❌ [FORM] Error lors de l\'enregistrement de l\'article :', err);
                            ispagAlert(ispagT('Error while saving'));
                            resetButtons(submitBtn, cancelBtn, originalBtnHtml);
                            $articleList.removeClass('is-loading');
                        });
                });

                // Ajouter les boutons au footer
                footer.append(previousBtn, validBtn);

                // Ajouter le footer à la modale
                $('#ispag-product-modal-content').append(footer);

                $(document).trigger('ispag_new_tank_modal_loaded');
            } 
            // else {
            //     $('.ispag-modal-footer').remove();
            // }

            attachEditModalEvents();
            bindStandardTitleListener();

            // Article choisi sur une carte : le champ titre le reçoit, l'écouteur ci-dessus remplit description, prix et fournisseur
            if (prefillArticle && prefillArticle.title) {
                const titleField = document.getElementById('article-title');
                if (titleField) {
                    titleField.value = prefillArticle.title;
                    titleField.dispatchEvent(new Event('change', { bubbles: true }));
                }
            }
        };

        // Si les éléments à masquer existent, on fait l'animation puis on met à jour
        if ($elementsToFade.length > 0) {
            $elementsToFade.fadeOut(150, updateModalContent);
        } else {
            // Si pour une raison quelconque ils n'existent pas ou sont déjà masqués, on met à jour directement
            updateModalContent();
        }
    });
});

jQuery(document).on('click', '#generate-purchase-requests', async function () {
    const $btn = jQuery(this);
    const deal_id = $btn.data('deal-id');
    const msgBox = document.getElementById('ispag-bulk-message');
    const originalHtml = $btn.html();

    // console.log(`🛒 [BULK] Clic sur 'Générer les demandes d'achat' pour le deal ${deal_id}. Demande de confirmation...`);

    const confirmed = await ispagConfirm(ispag_texts.generate_purchase, {
        labelOk: ispag_texts.yes,
        labelCancel: ispag_texts.cancel,
        danger: true,
    });

    if (!confirmed) {
        // console.log("❌ [BULK] Génération annulée par l'utilisateur.");
        return;
    }

    $btn.prop('disabled', true).css('opacity', '0.7')
        .html('<span class="dashicons dashicons-update spin"></span> Loading...');

    // console.log(`🔄 [BULK] Envoi de la requête de génération pour le deal ${deal_id}...`);

    jQuery.post(ispagVars.ajaxurl, {
        action: 'ispag_generate_purchase_requests',
        deal_id: deal_id
    }, function (response) {
        if (response.success) {
// console.log(`✅ [BULK] Demandes d'achat générées avec succès pour le deal ${deal_id}.`);
            $btn.remove();
            // msgBox.textContent = response.data.message;
            // msgBox.style.display = 'block';
            // msgBox.style.backgroundColor = '#d4edda';
            // msgBox.style.color = '#155724';
            // msgBox.style.border = '1px solid #c3e6cb';
            // setTimeout(() => { msgBox.style.display = 'none'; }, 1000);
        } else {
            console.error(`❌ [BULK] Error lors de la génération :`, response.data?.message);
            $btn.prop('disabled', false).css('opacity', '1').html(originalHtml);
            msgBox.textContent = response.data?.message || 'Unknown error';
            msgBox.style.display = 'block';
            msgBox.style.backgroundColor = '#f8d7da';
            msgBox.style.color = '#721c24';
            msgBox.style.border = '1px solid #f5c6cb';
        }
        if (typeof reloadArticleList === 'function') reloadArticleList();
    });
});
// =============================================
// 6. GESTION DES ACTIONS EN MASSE (CORRIGÉ POUR CHARGEMENT DYNAMIQUE)
// =============================================

document.addEventListener('DOMContentLoaded', function () {
    const bulkDiv = document.querySelector('.ispag-bulk-actions');
    if (bulkDiv) {
        bulkDiv.style.display = 'none'; // Masqué par défaut au démarrage
    }
});

// Utilisation de la délégation d'événements sur le document global
document.addEventListener('change', function (event) {
    const bulkDiv = document.querySelector('.ispag-bulk-actions');
    const selectAll = document.getElementById('select-all-articles');
    const container = document.querySelector('#display_article_page');

    if (!bulkDiv || !container) return;

    // 1. Si on coche / décoche "Sélectionner tout"
    if (event.target && event.target.id === 'select-all-articles') {
        const currentCheckboxes = container.querySelectorAll('.ispag-article-checkbox');
        currentCheckboxes.forEach(cb => cb.checked = event.target.checked);
        bulkDiv.style.display = event.target.checked ? 'block' : 'none';
    }

    // 2. Si on coche / décoche un article individuel
    if (event.target && event.target.matches('.ispag-article-checkbox')) {
        const currentCheckboxes = container.querySelectorAll('.ispag-article-checkbox');
        if (selectAll) {
            selectAll.checked = [...currentCheckboxes].every(c => c.checked);
        }
        const hasChecked = [...currentCheckboxes].some(c => c.checked);
        bulkDiv.style.display = hasChecked ? 'block' : 'none';
    }
});


// =============================================
// FONCTION UTILITAIRE : remettre le formulaire des actions groupées à son état initial
// (champs vidés, cases à trois états de nouveau « inchangé »)
// =============================================
function resetBulkForm(bulkDiv) {
    bulkDiv = bulkDiv || document.querySelector('.ispag-bulk-actions');
    if (!bulkDiv) return;

    // Dates, remise… : valeur d'origine du balisage (vide par défaut). Les champs cachés (deal-id, achat-id) ne sont pas touchés.
    bulkDiv.querySelectorAll('input:not([type="hidden"]):not([type="checkbox"]):not([type="radio"])').forEach(function (input) {
        input.value = input.defaultValue;
    });

    // Cases à trois états : retour à l'état neutre (indéterminé = « ne pas toucher »)
    bulkDiv.querySelectorAll('.ispag-toggle-chip').forEach(function (label) {
        const checkbox = label.querySelector('input[type="checkbox"]');
        if (!checkbox) return;
        label.dataset.state = 'unchanged';
        checkbox.checked = false;
        checkbox.indeterminate = true;
    });
}
window.ispagResetBulkForm = resetBulkForm;

// =============================================
// FONCTION UTILITAIRE : Masquer la barre bulk et réinitialiser le bouton
// =============================================
function hideBulkActions() {
    const bulkDiv = document.querySelector('.ispag-bulk-actions');
    const selectAll = document.getElementById('select-all-articles');
    const container = document.querySelector('#display_article_page');
    const applyBulkButton = document.getElementById('apply-bulk-update');

    // 1. Masquer le bloc et remettre ses champs / cases à leur état initial
    if (bulkDiv) {
        bulkDiv.style.display = 'none';
        resetBulkForm(bulkDiv);
    }

    // 2. Décocher "Sélectionner tout" et les articles
    if (selectAll) {
        selectAll.checked = false;
    }
    if (container) {
        container.querySelectorAll('.ispag-article-checkbox').forEach(cb => cb.checked = false);
    }

    // 3. Réinitialiser le bouton d'action en masse (spinner et état désactivé)
    if (applyBulkButton) {
        applyBulkButton.disabled = false;
        applyBulkButton.classList.remove('ispag-btn-loading');
        
        const spinnerIcon = applyBulkButton.querySelector('.ispag-btn-spinner-icon');
        const btnLabel = applyBulkButton.querySelector('.ispag-btn-label');
        
        if (spinnerIcon) {
            spinnerIcon.style.display = 'none';
            spinnerIcon.classList.remove('spin');
        }
        if (btnLabel) {
            btnLabel.style.display = 'inline';
        }
    }
}

// =============================================
// GESTION DES ACTIONS EN MASSE (Délégation d'événements)
// =============================================
document.addEventListener('change', function (event) {
    const bulkDiv = document.querySelector('.ispag-bulk-actions');
    const selectAll = document.getElementById('select-all-articles');
    const container = document.querySelector('#display_article_page');

    if (!bulkDiv || !container) return;

    // 1. Si on coche / décoche "Sélectionner tout"
    if (event.target && event.target.id === 'select-all-articles') {
        const currentCheckboxes = container.querySelectorAll('.ispag-article-checkbox');
        currentCheckboxes.forEach(cb => cb.checked = event.target.checked);
        bulkDiv.style.display = event.target.checked ? 'block' : 'none';
    }

    // 2. Si on coche / décoche un article individuel
    if (event.target && event.target.matches('.ispag-article-checkbox')) {
        const currentCheckboxes = container.querySelectorAll('.ispag-article-checkbox');
        if (selectAll) {
            selectAll.checked = [...currentCheckboxes].every(c => c.checked);
        }
        const hasChecked = [...currentCheckboxes].some(c => c.checked);
        bulkDiv.style.display = hasChecked ? 'block' : 'none';
    }
});


// Initialisation des toggles tristate (en déléguant ou en l'appelant après l'injection AJAX de vos articles)
function initTristateToggle(label) {
    // Si déjà initialisé, on ne réattache pas les événements
    if (label.dataset.tristateInit === 'true') return;
    label.dataset.tristateInit = 'true';

    const checkbox = label.querySelector('input[type="checkbox"]');
    if (!checkbox) return;

    // État initial : neutre
    label.dataset.state = 'unchanged';
    checkbox.checked = false;
    checkbox.indeterminate = true;

    // Attacher l'événement au clic sur le label en ciblant spécifiquement la logique
    label.addEventListener('click', function (event) {
        // Empêcher le comportement natif de bascule automatique du label vers le checkbox
        event.preventDefault();

        const currentState = label.dataset.state;
        let nextState;

        // Cycle des états : unchanged -> checked -> unchecked -> unchanged
        if (currentState === 'unchanged') {
            nextState = 'checked';
        } else if (currentState === 'checked') {
            nextState = 'unchecked';
        } else {
            nextState = 'unchanged';
        }

        // 1. Mise à jour du dataset sur le label (pour le CSS)
        label.dataset.state = nextState;

        // 2. Mise à jour explicite des propriétés de la checkbox
        if (nextState === 'unchanged') {
            checkbox.checked = false;
            checkbox.indeterminate = true;
        } else if (nextState === 'checked') {
            checkbox.checked = true;
            checkbox.indeterminate = false;
        } else { // unchecked
            checkbox.checked = false;
            checkbox.indeterminate = false;
        }

        // 3. Déclencher un événement 'change' si d'autres scripts réagissent à cette case
        checkbox.dispatchEvent(new Event('change', { bubbles: true }));
    });
}
 
// Appliquer aux éléments déjà présents ET s'assurer de les initialiser si rechargés dynamiquement
document.querySelectorAll('.ispag-toggle-chip').forEach(initTristateToggle);

// =============================================
// SUPPRESSION EN MASSE (manage_order) — fiche projet
// =============================================
document.addEventListener('click', async function (event) {
    const delBtn = event.target.closest('#bulk-delete-articles');
    if (!delBtn) return;
    // Fiche achat : ses actions groupées sont gérées par ispag-achats (details-achat.js)
    if (delBtn.closest('.ispag-bulk-actions[data-achat-id]')) return;

    event.preventDefault();
    // la case « tout sélectionner » porte la même classe mais n'a pas d'identifiant d'article
    const ids = [...document.querySelectorAll('.ispag-article-checkbox:checked')].map(cb => cb.dataset.articleId).filter(Boolean);
    if (!ids.length) { ispagAlert(ispagT('No article selected')); return; }

    const message = ispagT('Delete the %d selected articles? Their sub-articles are deleted with them. This cannot be undone.').replace('%d', ids.length);
    const confirmed = await ispagConfirm(message, { labelOk: ispag_texts.delete, labelCancel: ispag_texts.cancel, danger: true });
    if (!confirmed) return;

    delBtn.disabled = true;
    const send = (confirmOrder) => fetch(ispag_texts.ajax_url, {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: new URLSearchParams({
            action: 'ispag_bulk_delete_articles',
            articles: ids.join(','),
            deal_id: document.getElementById('deal-id')?.value || '',
            confirm_order: confirmOrder ? '1' : '0',
            _ajax_nonce: ispag_texts.nonce
        })
    }).then(res => res.json());

    send(false)
    .then(async response => {
        // Articles d'une commande : seul l'admin peut les supprimer, après avoir lu l'explication
        if (!response.success && response.data && response.data.needs_order_confirm) {
            if (!(await ispagConfirm(response.data.message, { labelOk: ispag_texts.delete, labelCancel: ispag_texts.cancel, danger: true, text: true }))) return null;
            return send(true);
        }
        return response;
    })
    .then(response => {
        if (!response) return;
        if (response.success) {
            hideBulkActions();
            if (typeof reloadArticleList === 'function') reloadArticleList();
        } else {
            ispagAlert((response.data && response.data.message) || ispagT('Error while deleting'));
        }
    })
    .catch(() => ispagAlert(ispagT('Error while deleting')))
    .finally(() => { delBtn.disabled = false; });
});

// =============================================
// ECOUTEUR DU BOUTON D'APPLICATION EN MASSE
// =============================================
document.addEventListener('click', function (event) {
    const applyBulkButton = event.target.closest('#apply-bulk-update');
    if (!applyBulkButton) return;
    // Fiche achat : ses actions groupées sont gérées par ispag-achats (details-achat.js)
    if (applyBulkButton.closest('.ispag-bulk-actions[data-achat-id]')) return;

    event.preventDefault();

    const selectedIds = [...document.querySelectorAll('.ispag-article-checkbox:checked')].map(cb => cb.dataset.articleId);

    if (selectedIds.length === 0) {
        console.warn("⚠️ [BULK] No article selected.");
        ispagAlert(ispagT('No article selected'));
        return;
    }

    const spinnerIcon = applyBulkButton.querySelector('.ispag-btn-spinner-icon');
    const btnLabel = applyBulkButton.querySelector('.ispag-btn-label');

    function setButtonLoading(isLoading) {
        applyBulkButton.disabled = isLoading;
        applyBulkButton.classList.toggle('ispag-btn-loading', isLoading);
        if (spinnerIcon) {
            spinnerIcon.style.display = isLoading ? 'inline-block' : 'none';
            spinnerIcon.classList.toggle('spin', isLoading);
        }
        if (btnLabel) {
            btnLabel.style.display = isLoading ? 'none' : 'inline';
        }
    }

    // Contrôle : la livraison ne peut pas précéder le départ usine
    const bulkDep = document.getElementById('bulk-date-depart')?.value;
    const bulkEta = document.getElementById('bulk-date-eta')?.value;
    if (bulkDep && bulkEta && bulkEta < bulkDep) {
        ispagAlert(ispagT('The delivery date cannot be before the factory departure date.'));
        return;
    }

    setButtonLoading(true);

    const data = {
        action: 'ispag_bulk_update_articles',
        articles: selectedIds,
        deal_id: document.getElementById('deal-id')?.value,
        date_depart: document.getElementById('bulk-date-depart')?.value,
        date_eta: document.getElementById('bulk-date-eta')?.value,
        livre_date: document.getElementById('bulk-livre-date')?.value,
        invoiced_date: document.getElementById('bulk-invoiced-date')?.value,
        discount: document.getElementById('bulk-discount')?.value,
        _ajax_nonce: ispag_texts.nonce
    };

    const demandeOk = document.getElementById('bulk-demande-ok');
    if (demandeOk && !demandeOk.indeterminate) data.demande_ok = demandeOk.checked ? 1 : 0;

    const drawingOk = document.getElementById('bulk-drawing-ok');
    if (drawingOk && !drawingOk.indeterminate) data.drawing_ok = drawingOk.checked ? 1 : 0;

    // Variante : état indéterminé = ne pas toucher ; coché = mettre en variante ; décoché = recompter l'article
    const variantCb = document.getElementById('bulk-variant');
    if (variantCb && !variantCb.indeterminate) data.is_variant = variantCb.checked ? 1 : 0;

    fetch(ispag_texts.ajax_url, {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: new URLSearchParams(data)
    })
    .then(res => {
        const contentType = res.headers.get("content-type");
        if (contentType && contentType.includes("application/json")) return res.json();
        throw new Error('Invalid server response.');
    })
    .then(response => {
        if (response.success) {
            setTimeout(() => {
                hideBulkActions();
                if (typeof reloadArticleList === 'function') {
                    reloadArticleList();
                }
                if (typeof reload_bottom_btn === 'function') reload_bottom_btn();   // totaux (les variantes ne comptent pas)
            }, 50);
        } else {
            console.error("❌ [BULK] Error lors des modifications en masse :", response.data?.message);
            setButtonLoading(false);
        }
    })
    .catch(error => {
        setButtonLoading(false);
        console.error('❌ [BULK] Error lors de la requête fetch :', error);
    });
});
// =============================================
// 7. UTILITAIRES (Spinner, Rechargement, etc.)
// =============================================

/**
 * Affiche le spinner de chargement.
 */
function showSpinner() {
    // console.log("🌀 [UTIL] Affichage du spinner...");
    const spinner = document.getElementById('ispag-loading-spinner');
    if (spinner) {
        $('.ispag-article-list-overlay').show();
    }
}

/**
 * Masque le spinner de chargement.
 */
function hideSpinner() {
    // console.log("🌀 [UTIL] Masquage du spinner...");
    const spinner = document.getElementById('ispag-loading-spinner');
    if (spinner) {
        $('.ispag-article-list-overlay').hide();
    }
}

/**
 * Récupère le conteneur de la liste des articles.
 */
function getArticleListContainer() {
    const container = $('#display_ispag_article_list');
    // console.log("📦 [UTIL] Récupération du conteneur de la liste des articles :", container.length ? "Trouvé" : "Non trouvé");
    return container;
}
/**
 * Écouteur d'événement pour déclencher le rechargement des pièces jointes
 */
const eventsToListen = ['ispag:refresh-attachments', 'ispag:delete-attachments', 'ispag:attachment-uploaded', 'ispag:tank-updated'];

eventsToListen.forEach(eventName => {
    document.addEventListener(eventName, function (e) {
        // console.log(`🔄 [EVENT] Événement détecté : ${eventName}`, e.detail);
        reloadArticleList(); // ou reloadAttachmentList() selon ton besoin
    });
});

jQuery(document).on('ispag:tank-updated', function(e, tankId) {
    // Insérez ici votre appel AJAX pour recharger le bloc HTML de l'article/réservoir concerné, 
    // exactement comme vous le faites pour les pièces jointes avec ispag_refresh_attachments.
});
/**
 * Recharge la liste des articles pour un deal donné.
 * options.light  : ne recharge ni les statistiques du projet, ni l'avis de coefficient, ni le bouton d'achat (inutile quand les montants ne changent pas, ex. déplacement d'un article de groupe).
 * options.onDone : appelée une fois la requête terminée (succès ou échec).
 */
function reloadArticleList(keepModal = false, options = {}) {
    const container = document.querySelector('.ispag-articles-list');
    const deal_id = container ? container.getAttribute('data-deal-id') : null;

    if (!deal_id) {
        // Pas de liste d'articles sur cette page : rien à recharger (avertissement seulement si la liste existe sans deal_id)
        if (container) console.warn("⚠️ [UTIL] deal_id absent de l'élément .ispag-articles-list");
        return;
    }

    // console.log(`🔄 [UTIL] Rechargement de la liste des articles pour le deal ${deal_id}...`);

    if (!keepModal) closeIspagModal();
    const $listContainer = getArticleListContainer();
    $listContainer.addClass('is-reloading');

    $.ajax({
        url: ajaxurl,
        type: 'POST', 
        data: { action: 'ispag_reload_article_list', deal_id: deal_id },
        success: function (response) {
            // console.log(`✅ [UTIL] Liste des articles rechargée pour le deal ${deal_id}.`);
            // L'état replié d'un groupe n'existe que dans le DOM : on le relève avant de remplacer la liste, puis on le réapplique.
            const collapsedGroups = ispagGetCollapsedGroups();
            $('.ispag-articles-list').html(response);
            ispagRestoreCollapsedGroups(collapsedGroups);
            if (!options.light) reload_bottom_btn();
            attachViewModalEvents();
            attachEditModalEvents();
            bindStandardTitleListener();
            if (!options.light) {
                reloadProjectStats();
                if (typeof refreshCoefNotice === 'function') {
                    refreshCoefNotice(deal_id);
                }
            }
            document.dispatchEvent(new CustomEvent('articles_loaded'));
        },
        error: function (error) {
            console.error('❌ [UTIL] Error lors du rechargement des articles :', error);
        },
        complete: function () {
            hideSpinner();
            $listContainer.removeClass('is-reloading');
            if (typeof options.onDone === 'function') options.onDone();
        }
    });
}

/**
 * Recharge le bouton "Générer les demandes d'achat" en bas de page.
 */
function reload_bottom_btn() {
    const deal_id = getUrlParam('deal_id');
    if (!deal_id) {
        console.warn("⚠️ [UTIL] deal_id non trouvé dans reload_bottom_btn().");
        return;
    }

    // console.log(`🔄 [UTIL] Rechargement du bouton du bas pour le deal ${deal_id}...`);

    const requestId = window.lastBtnRequestId = (window.lastBtnRequestId || 0) + 1;

    fetch(ajaxurl, {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: 'action=ajax_get_generate_po_button&deal_id=' + encodeURIComponent(deal_id)
    })
    .then(res => res.text())
    .then(text => {
        try {
            const data = JSON.parse(text);
            if (requestId !== (window.lastBtnRequestId || 0)) {
                // console.log("⏭️ [UTIL] Requête obsolète, ignorée.");
                return;
            }
            if (data.success && data.data.trim()) {
                // console.log("✅ [UTIL] Bouton rechargé avec succès.");
                // Cherché maintenant, pas au départ de la requête : la carte des boutons a pu arriver entre-temps avec le sien (bouton en double)
                document.querySelectorAll('#generate-purchase-requests').forEach(btn => btn.remove());
                const anchor = document.getElementById('ispag-add-article');
                if (anchor) anchor.insertAdjacentHTML('afterend', data.data);
            }
        } catch (e) {
            console.error("❌ [UTIL] Error JSON dans reload_bottom_btn :", e);
            console.error("Réponse reçue :", text);
        }
    })
    .catch(err => console.error("❌ [UTIL] Error Fetch dans reload_bottom_btn :", err));
}

/**
 * Recharge les statistiques du projet.
 */
function reloadProjectStats() {
    const container = document.querySelector('.ispag-articles-list');
    const deal_id = container ? container.getAttribute('data-deal-id') : null;

    if (!deal_id) {
        console.warn("⚠️ [UTIL] deal_id non trouvé dans reloadProjectStats().");
        return;
    }

    // console.log(`🔄 [UTIL] Rechargement des statistiques du projet pour le deal ${deal_id}...`);

    jQuery.ajax({
        url: ajaxurl,
        type: 'POST',
        data: { action: 'ispag_display_deal_stats', deal_id: deal_id },
        success: function (response) {
            if (response.success && response.data && response.data.html) {
                // console.log("✅ [UTIL] Statistiques du projet rechargées.");
                $("#ispag_project_stat").replaceWith(response.data.html);
                ispagApplyStatsCollapsed();
            } else {
                console.error("❌ [UTIL] Réponse AJAX invalide ou erreur renvoyée.", response);
            }
        },
        error: function (error) {
            console.error("❌ [UTIL] Error lors du rechargement des statistiques du projet :", error);
        }
    });
}

/**
 * Récupère un paramètre d'URL (query, route spécifique ou dernier segment).
 * @param {string} key - Le nom du paramètre.
 * @returns {string|null} - La valeur du paramètre ou null.
 */
function getUrlParam(key) {
    // 1. Paramètre de requête (?deal_id=123 ou ?key=123)
    const queryValue = new URLSearchParams(window.location.search).get(key);
    if (queryValue) {
        return queryValue;
    }

    // Nettoyage des segments du pathname (retire les slashes vides)
    const segments = window.location.pathname.split('/').filter(Boolean);

    // 2. Recherche après un segment clé (ex: /project-detail/123 ou /projectdetail/123)
    const keyIndex = segments.findIndex(seg => 
        seg.toLowerCase().includes('project') || seg.toLowerCase() === key.toLowerCase()
    );
    
    if (keyIndex !== -1 && keyIndex + 1 < segments.length) {
        const candidate = segments[keyIndex + 1];
        if (!isNaN(candidate)) return candidate;
    }

    // 3. Fallback : renvoie le dernier segment de l'URL s'il s'agit d'un ID numérique
    const lastSegment = segments[segments.length - 1];
    if (lastSegment && !isNaN(lastSegment)) {
        return lastSegment;
    }

    console.warn(`⚠️ [UTIL] Paramètre '${key}' non trouvé dans l'URL.`);
    return null;
}

// Initialisation du compteur de requêtes pour éviter les conflits
window.lastBtnRequestId = window.lastBtnRequestId || 0;

// =============================================
// 8. MODAL DE CONFIRMATION STYLISÉE
// =============================================

/**
 * Remplace window.confirm() par une modal stylisée.
 * @param {string} message - Le message à afficher.
 * @param {Object} options - Options pour les boutons (labelOk, labelCancel, labelAlt, danger).
 * @returns {Promise<boolean|string>} - true si l'utilisateur confirme, 'alt' pour le 3e bouton (si labelAlt), false sinon.
 */
// ispagConfirm() / ispagAlert() : définies dans ispag-dialogs.js (chargé sur toutes les pages, partagé par les plugins ISPAG).

// ── Checkbox "prix manuel" ────────────────────────────────────────────
// console.log("💰 [CHECKBOX] Configuration des checkbox 'prix manuel'...");
$(document).on('change', '.js-is-manual-checkbox', function () {
    const $container = $(this).closest('.detail-block');
    const $priceInput = $container.find('.js-sales-price-input');
    const isChecked = $(this).is(':checked');

    // console.log(`💰 [CHECKBOX] Checkbox 'prix manuel' ${isChecked ? 'cochée' : 'décochée'}.`);

    if (isChecked) {
        $priceInput.prop('disabled', false).focus().css('background-color', '#fff');
    } else {
        $priceInput.prop('disabled', true).css('background-color', '#f0f0f0');
    }
});

/**
 * Remet les boutons du formulaire en état après un échec, pour pouvoir refaire un essai sans recharger la page.
 */
function resetButtons(btn, cancel, oldHtml) {
    btn.prop('disabled', false).html(oldHtml).removeClass('ispag-btn-loading');
    cancel.prop('disabled', false);
    jQuery('.is-loading').removeClass('is-loading');
}

// --- Blocs articles (projets et achats) : menu ⋯, clic sur la ligne, surbrillance de la sélection ---
function ispagCloseMoreMenus() {
    $('.ispag-more.is-open').removeClass('is-open').find('.ispag-more-toggle').attr('aria-expanded', 'false');
    $('.ispag-more-menu.is-fixed').removeClass('is-fixed').css({ top: '', left: '' });
}
$(document).on('click', '.ispag-more-toggle', function (e) {
    e.stopPropagation();
    const $more = $(this).closest('.ispag-more');
    const open = !$more.hasClass('is-open');
    ispagCloseMoreMenus();
    if (!open) { return; }
    ispagMoreOpenedAt = Date.now();
    $more.addClass('is-open');
    $(this).attr('aria-expanded', 'true');
    // Menu en position fixe : il n'est pas coupé par le conteneur (dernier article de la liste)
    const $menu = $more.find('.ispag-more-menu');
    const r = this.getBoundingClientRect();
    const mh = $menu.outerHeight(), mw = $menu.outerWidth();
    const top = (r.bottom + mh + 8 > window.innerHeight && r.top - mh - 4 > 0) ? r.top - mh - 4 : r.bottom + 4;
    $menu.addClass('is-fixed').css({ top: top + 'px', left: Math.max(8, r.right - mw) + 'px' });
});
let ispagMoreOpenedAt = 0;
$(window).on('resize', ispagCloseMoreMenus);
document.addEventListener('scroll', function () { if (Date.now() - ispagMoreOpenedAt > 400) { ispagCloseMoreMenus(); } }, true);
$(document).on('click', function (e) {
    if (!$(e.target).closest('.ispag-more').length) { ispagCloseMoreMenus(); }
});
// Détail du calcul du prix : au toucher (iPad, pas de survol) ou au clic, sans ouvrir la fenêtre de l'article
function ispagClosePriceDetail() { $('.ispag-price-detail-pop').remove(); }
$(document).on('click', '.ispag-price-detail-toggle, .ispag-price-flag--fullcost', function (e) {
    if ($(e.target).closest('.ispag-reseller-validate').length) { return; }
    e.preventDefault();
    e.stopPropagation();
    const $el = $(this).closest('.ispag-price-detail-toggle').length ? $(this).closest('.ispag-price-detail-toggle') : $(this);
    const wasOpen = $el.hasClass('is-detail-open');
    ispagClosePriceDetail();
    $('.is-detail-open').removeClass('is-detail-open');
    if (wasOpen) { return; }
    const text = $el.attr('data-price-detail') || $el.attr('title') || $el.attr('aria-label') || '';
    if (!text) { return; }
    $el.addClass('is-detail-open');
    const $pop = $('<div class="ispag-price-detail-pop" role="dialog"></div>').text(text).appendTo('body');
    const r = this.getBoundingClientRect();
    const pw = $pop.outerWidth(), ph = $pop.outerHeight();
    const left = Math.max(8, Math.min(r.right - pw, window.innerWidth - pw - 8));
    const top = (r.bottom + ph + 8 > window.innerHeight && r.top - ph - 6 > 0) ? r.top - ph - 6 : r.bottom + 6;
    $pop.css({ top: top + 'px', left: left + 'px' });
});
$(document).on('keydown', '.ispag-price-detail-toggle', function (e) {
    if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); $(this).trigger('click'); }
    if (e.key === 'Escape') { ispagClosePriceDetail(); $('.is-detail-open').removeClass('is-detail-open'); }
});
$(document).on('click', function (e) {
    if (!$(e.target).closest('.ispag-price-detail-pop').length) { ispagClosePriceDetail(); $('.is-detail-open').removeClass('is-detail-open'); }
});
document.addEventListener('scroll', function (e) {
    const pop = document.querySelector('.ispag-price-detail-pop');
    if (pop && !(e.target instanceof Node && pop.contains(e.target))) { ispagClosePriceDetail(); $('.is-detail-open').removeClass('is-detail-open'); }
}, true);

$(document).on('click', '.ispag-article--row', function (e) {
    if ($(e.target).closest('a, button, input, select, textarea, label, .ispag-more, .ispag-loading-overlay, .ispag-product-modal, .ispag-price-detail-toggle, .ispag-price-flag, .ispag-price-detail-pop').length) { return; }
    $(this).find('.ispag-btn-view').first().trigger('click');
});

$(document).on('change', '.ispag-article-checkbox', function () {
    $('.ispag-article--row').each(function () {
        $(this).toggleClass('is-selected', $(this).find('.ispag-article-checkbox').prop('checked'));
    });
});

function ispagSetGroupCollapsed($wrap, collapsed) {
    $wrap.toggleClass('is-collapsed', collapsed);
    $wrap.find('> .ispag-article-group-header .ispag-group-toggle').attr('aria-expanded', collapsed ? 'false' : 'true');
}

$(document).on('click', '.ispag-group-toggle', function () {
    const $wrap = $(this).closest('.ispag-article-group-wrapper');
    ispagSetGroupCollapsed($wrap, !$wrap.hasClass('is-collapsed'));
});

/* Groupes repliés, identifiés par leur nom brut (data-group ; '' = groupe sans nom « Général ») et par leur liste (actifs / archivés,
   un même nom de groupe pouvant exister dans les deux). Utilisé par reloadArticleList() pour que la modification d'un article
   ne redéplie pas tous les groupes. Les listes étant imbriquées dans la réponse, on ne s'appuie pas sur leur position. */
function ispagGroupKey($wrap) {
    return ($wrap.closest('.ispag-list-archived').length ? 'archived' : 'active') + '|' + String($wrap.attr('data-group') || '');
}
function ispagGetCollapsedGroups() {
    return $('.ispag-article-group-wrapper.is-collapsed').map(function () { return ispagGroupKey($(this)); }).get();
}
function ispagRestoreCollapsedGroups(state) {
    if (!state || !state.length) return;
    $('.ispag-article-group-wrapper').each(function () {
        if (state.indexOf(ispagGroupKey($(this))) !== -1) ispagSetGroupCollapsed($(this), true);
    });
}



/* Bloc stats du projet : repliable, état mémorisé par navigateur */
function ispagApplyStatsCollapsed() {
    // Replié par défaut : seul un choix explicite « déplié » (0) est mémorisé
    let collapsed = true;
    try { collapsed = localStorage.getItem('ispag_stats_collapsed') !== '0'; } catch (e) {}
    const box = document.getElementById('ispag_project_stat');
    if (!box) return;
    box.classList.toggle('is-collapsed', collapsed);
    const head = box.querySelector('.ispag-stats-head');
    if (head) head.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
}
(function () {
    function toggle(head) {
        const box = head.closest('#ispag_project_stat');
        if (!box) return;
        const collapsed = box.classList.toggle('is-collapsed');
        head.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
        try { localStorage.setItem('ispag_stats_collapsed', collapsed ? '1' : '0'); } catch (e) {}
    }
    document.addEventListener('click', function (e) {
        const head = e.target.closest && e.target.closest('#ispag_project_stat .ispag-stats-head');
        if (head) toggle(head);
    });
    document.addEventListener('keydown', function (e) {
        if (e.key !== 'Enter' && e.key !== ' ') return;
        const head = e.target.closest && e.target.closest('#ispag_project_stat .ispag-stats-head');
        if (head) { e.preventDefault(); toggle(head); }
    });
})();
document.addEventListener('DOMContentLoaded', ispagApplyStatsCollapsed);


/* Document chargé (dropzone de la colonne de droite ou modal) lié à un article : on recharge le bloc de cet article */
jQuery(document).on('ispag:attachment-uploaded', function (e, data) {
    const articleId = parseInt(data && data.articleId, 10);
    if (!articleId) return;
    const $row = jQuery('.ispag-article[data-article-id="' + articleId + '"]');
    if (!$row.length) return;

    $row.addClass('is-loading');
    jQuery.post(ajaxurl, {
        action: 'ispag_reload_article_row',
        article_id: articleId,
        is_secondary: $row.hasClass('ispag-article-secondary') ? 1 : 0,
        is_archived: $row.hasClass('ispag-archived') ? 'true' : 'false',
        is_purchase: ispagIsPurchasePage() ? 'true' : 'false'
    }).done(function (rowHtml) {
        if (typeof rowHtml === 'string' && rowHtml.trim() !== '') {
            const $new = jQuery(rowHtml);
            $row.replaceWith($new);
            $new.filter('.ispag-article').addClass('is-updated');
            ['attachEditModalEvents', 'attachViewModalEvents', 'bindStandardTitleListener'].forEach(function (fn) {
                if (typeof window[fn] === 'function') { try { window[fn](); } catch (err) { console.warn(fn, err); } }
            });
        } else {
            $row.removeClass('is-loading');
        }
    }).fail(function () { $row.removeClass('is-loading'); });
});


/* ==========================================================================
   Fenêtre article : bandeau « article standard », total de ligne en direct, Ctrl + Entrée pour enregistrer
   ========================================================================== */
(function () {
    'use strict';
    function form() { return document.getElementById('ispag-edit-article-form'); }
    function num(v) { var n = parseFloat(String(v == null ? '' : v).replace(/['\s]/g, '').replace(',', '.')); return isNaN(n) ? 0 : n; }
    function fmt(n) { return n.toLocaleString('fr-CH', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); }

    function updateSummary() {
        var f = form(); if (!f) return;
        var total = document.getElementById('ispag-art-summary-total'), note = document.getElementById('ispag-art-summary-note');
        if (!total) return;
        var q = f.querySelector('[name="qty"]'), p = f.querySelector('[name="sales_price"]'), d = f.querySelector('[name="discount"]'), v = f.querySelector('[name="is_variant"]');
        var net = num(p && p.value) * (1 - num(d && d.value) / 100);
        total.textContent = fmt(net * num(q && q.value));
        var variant = !!(v && v.checked);
        total.classList.toggle('is-excluded', variant);
        if (note) note.textContent = variant ? (window.ispag_texts && ispag_texts.variant_note ? ispag_texts.variant_note : '') : '';
    }
    document.addEventListener('input', function (e) { if (e.target.closest && e.target.closest('#ispag-edit-article-form')) updateSummary(); });
    document.addEventListener('change', function (e) { if (e.target.closest && e.target.closest('#ispag-edit-article-form')) updateSummary(); });
    // Le formulaire est injecté par Ajax : on recalcule dès qu'il apparaît
    new MutationObserver(function () { if (form() && !form().dataset.summaryReady) { form().dataset.summaryReady = '1'; updateSummary(); } })
        .observe(document.body, { childList: true, subtree: true });

    // Article standard choisi dans la liste du titre : le bandeau l'indique ; « Détacher » retire le lien avec le catalogue
    document.addEventListener('change', function (e) {
        if (!e.target || e.target.id !== 'article-title') return;
        setTimeout(function () {
            var f = form(), id = f && f.querySelector('[name="IdArticleStandard"]'), b = document.getElementById('ispag-standard-banner');
            if (b && id) b.hidden = !(parseInt(id.value, 10) > 0);
        }, 600);   // le champ est rempli après la réponse Ajax de bindStandardTitleListener
    });
    document.addEventListener('click', function (e) {
        var d = e.target.closest && e.target.closest('.ispag-standard-detach'); if (!d) return;
        var f = form(), id = f && f.querySelector('[name="IdArticleStandard"]');
        if (id) { id.value = 0; id.dispatchEvent(new Event('change', { bubbles: true })); }
        var b = document.getElementById('ispag-standard-banner'); if (b) b.hidden = true;
        // Sans lien au catalogue, la ligne reprendra l'image de son type
        var t = document.getElementById('article-title'), w = document.querySelector('#modal_img .image-wrapper');
        if (w && t && ['1', '5', '500'].indexOf(String(t.dataset.type)) === -1) ispagSetModalImage(w.dataset.typeImage || '');
    });

    updateSummary();

    // Trame commune : quantité, prix et total de l'en-tête suivent la saisie (l'affichage de départ vient du serveur)
    function updateHeader(e) {
        var f = form(), head = document.querySelector('#ispag-modal-product .ispag-av-header.is-live');
        if (!f || !head || !e.target.closest || !e.target.closest('#ispag-edit-article-form')) return;
        var field = function (n) { return f.querySelector('[name="' + n + '"]'); };
        var set = function (k, text) { var el = head.querySelector('[data-live="' + k + '"]'); if (el) el.textContent = text; return el; };
        var space = function (n) { return n.toFixed(2).replace(/\B(?=(\d{3})+(?!\d))/g, ' '); };   // même écriture que number_format() côté serveur
        var qty = num(field('qty') && field('qty').value), price = field('sales_price'), manual = field('is_manual_price'), master = field('master_article');
        set('qty', String(qty));
        // Prix calculé à partir du réservoir : la nouvelle valeur n'est connue qu'à l'enregistrement
        if (/^(tank\[|is_manual_price$)/.test(e.target.name || '') && manual && !manual.checked) {
            var stale = head.querySelector('.ispag-av-stale'); if (stale) stale.hidden = false;
        }
        if (!price) return;   // prix non modifiables pour ce compte
        var discount = master && parseInt(master.value, 10) > 0 ? 0 : num(field('discount') && field('discount').value);
        set('gross', num(price.value).toFixed(2));
        var d = set('discount', '−' + discount.toFixed(2) + '%'); if (d) d.hidden = !(discount > 0);
        var total = set('total', space(Math.round(num(price.value) * (100 - discount)) / 100 * qty));
        var variant = field('is_variant') || f.querySelector('.ispag-variant-toggle input[type="checkbox"]');
        if (total && variant) total.parentNode.classList.toggle('is-excluded', !!variant.checked);
    }
    document.addEventListener('input', updateHeader);
    document.addEventListener('change', updateHeader);
    document.addEventListener('ispag:article-fields-set', updateHeader);

    // Ctrl / Cmd + Entrée : enregistrer sans quitter le clavier
    document.addEventListener('keydown', function (e) {
        if (e.key !== 'Enter' || !(e.ctrlKey || e.metaKey)) return;
        var f = form(); if (!f || !f.offsetParent) return;
        var btn = document.querySelector('#ispag-modal-product .ispag-modal-footer button[type="submit"]');
        if (btn && !btn.disabled) { e.preventDefault(); btn.click(); }
    });
})();


// =============================================
// Contrôle des dates : la livraison ne peut pas précéder le départ usine (fenêtre article et actions groupées)
// =============================================
document.addEventListener('change', function (e) {
    const t = e.target;
    if (!t || !t.matches || !t.matches('input[name="date_depart"], input[name="date_eta"], #bulk-date-depart, #bulk-date-eta')) return;
    const scope = t.closest('form') || document;
    const dep = scope.querySelector('input[name="date_depart"], #bulk-date-depart');
    const eta = scope.querySelector('input[name="date_eta"], #bulk-date-eta');
    if (!dep || !eta) return;
    eta.min = dep.value || '';                                  // le sélecteur de date refuse les jours avant le départ
    const bad = dep.value && eta.value && eta.value < dep.value;
    eta.setCustomValidity(bad ? ispagT('The delivery date cannot be before the factory departure date.') : '');
    if (bad) eta.reportValidity();
});


/* ==========================================================================
   Glisser-déposer d'un article vers un autre groupe (après confirmation)
   - on attrape la poignée .ispag-drag-handle d'un article principal (ses sous-articles le suivent) ;
   - on le dépose sur un autre groupe (.ispag-article-group-wrapper, titre compris, même replié) ;
   - ispagConfirm demande confirmation, puis ispag_move_article_group enregistre et la liste est rechargée.
   Pas de glisser-déposer sur la page des achats ni sur écran tactile (HTML5 drag & drop).
   ========================================================================== */
(function ($) {
    'use strict';
    var dragged = null;   // { id, title, fromRaw, fromLabel, hasSub }

    function onPurchasePage() { return ispagIsPurchasePage(); }
    function groupRaw($wrap) { return String($wrap.attr('data-group') || ''); }
    function groupLabel($wrap) { return $.trim($wrap.find('.ispag-article-group-header h3').first().text()); }
    /** Curseur d'attente sur toute la page + liste estompée et non cliquable pendant l'enregistrement et le rechargement. */
    function setBusy(on) {
        document.documentElement.classList.toggle('ispag-busy', !!on);
        $('#display_ispag_article_list').toggleClass('is-moving', !!on);
    }
    function endDrag() {
        dragged = null;
        $('.ispag-article--row.is-dragging').removeClass('is-dragging');
        $('.ispag-article-group-wrapper.is-drop-target').removeClass('is-drop-target');
        $('.ispag-articles-list.is-drag-active').removeClass('is-drag-active');
    }

    $(document).on('dragstart', '.ispag-drag-handle', function (e) {
        if (onPurchasePage()) { e.preventDefault(); return; }
        var $row = $(this).closest('.ispag-article--row');
        var $wrap = $row.closest('.ispag-article-group-wrapper');
        var id = parseInt($row.attr('data-article-id'), 10);
        if (!$row.length || !$wrap.length || !id) { e.preventDefault(); return; }
        dragged = {
            id: id,
            title: $.trim($row.find('.ispag-article-title').first().text()),
            fromRaw: groupRaw($wrap),
            fromLabel: groupLabel($wrap),
            hasSub: $row.nextUntil('.ispag-article:not(.ispag-article-secondary)', '.ispag-article-secondary').length > 0
        };
        var dt = e.originalEvent.dataTransfer;
        dt.effectAllowed = 'move';
        try { dt.setData('text/plain', String(id)); dt.setDragImage($row[0], 16, 16); } catch (err) {}
        $row.addClass('is-dragging');
        $row.closest('.ispag-articles-list').addClass('is-drag-active');
    });
    $(document).on('dragend', '.ispag-drag-handle', endDrag);

    $(document).on('dragover', '.ispag-article-group-wrapper', function (e) {
        if (!dragged || groupRaw($(this)) === dragged.fromRaw) return;
        e.preventDefault();
        e.originalEvent.dataTransfer.dropEffect = 'move';
        $(this).addClass('is-drop-target');
    });
    $(document).on('dragleave', '.ispag-article-group-wrapper', function (e) {
        var rel = e.originalEvent.relatedTarget;
        if (rel && $.contains(this, rel)) return;
        $(this).removeClass('is-drop-target');
    });

    $(document).on('drop', '.ispag-article-group-wrapper', function (e) {
        if (!dragged) return;
        var $wrap = $(this);
        var toRaw = groupRaw($wrap);
        if (toRaw === dragged.fromRaw) return;
        e.preventDefault();   // sans cela, le navigateur insère le texte glissé dans le titre du groupe (contenteditable)

        var d = dragged;
        var toLabel = groupLabel($wrap);
        endDrag();

        var message = ispagT('Move the article "%s" from the group "%s" to the group "%s"?')
            .replace('%s', d.title).replace('%s', d.fromLabel).replace('%s', toLabel);
        if (d.hasSub) message += '\n' + ispagT('Its sub-articles move with it.');

        var ask = (typeof window.ispagConfirm === 'function')
            ? window.ispagConfirm(message, { text: true, labelOk: ispagT('Move'), labelCancel: (window.ispag_texts && ispag_texts.cancel) || undefined })
            : Promise.resolve(window.confirm(message));

        ask.then(function (ok) {
            if (ok !== true) return;
            setBusy(true);
            $.post(ispag_texts.ajax_url, {
                action: 'ispag_move_article_group',
                _ajax_nonce: ispag_texts.nonce,
                article_id: d.id,
                target_group: toRaw
            }).done(function (res) {
                if (res && res.success) {
                    reloadArticleList(true, { light: true, onDone: function () { setBusy(false); } });
                } else {
                    setBusy(false);
                    var msg = (res && res.data && res.data.message) ? res.data.message : ispagT('The article could not be moved.');
                    if (typeof window.ispagAlert === 'function') ispagAlert(msg); else window.alert(msg);
                }
            }).fail(function () {
                setBusy(false);
                var msg = ispagT('The article could not be moved.');
                if (typeof window.ispagAlert === 'function') ispagAlert(msg); else window.alert(msg);
            });
        });
    });
})(jQuery);
