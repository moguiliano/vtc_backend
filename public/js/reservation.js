// ============================================================================
// 📂 reservation.js – Logique liée à la réservation du trajet et calculs associés
// ============================================================================
// Ce module gère :
//  - les transitions entre les étapes du formulaire de réservation,
//  - l’appel au backend pour calculer distance/durée/prix,
//  - la mise à jour du récapitulatif et des champs cachés,
//  - l’injection d’infos sous la carte et dans les différents onglets.
// Il expose un objet global window.Reservation avec une méthode d’initialisation.
// ============================================================================

(function () {
  window.Reservation = {
    // =========================================================================
    // 🧾 setRecap(id, text) – remplit une valeur du récapitulatif (_recap.html.twig)
    // -------------------------------------------------------------------------
    // - Texte vide → la ligne entière (#recap_row_…) est masquée
    // =========================================================================
    setRecap: function (id, text) {
      const el = document.getElementById(id);
      if (!el) return;
      el.textContent = text || "";
      const row = document.getElementById(id.replace("recap_", "recap_row_"));
      if (row) row.hidden = !text;
    },

    // =========================================================================
    // 🚀 Initialise les événements liés à la réservation
    // -------------------------------------------------------------------------
    // - Bouton "goToVehicle" (passage à l’étape 2 + calcul trajet/prix)
    // - Bouton "nextRecapBtn" (passage à l’étape 3 + récap final)
    // =========================================================================
    setupReservationHandlers: function () {
      const goToVehicleBtn = document.getElementById("goToVehicle");
      const nextBtn = document.getElementById("nextRecapBtn");

      /**
       * 🧭 Affiche distance et durée sous la carte
       * -----------------------------------------------------------------------
       * - Lit les infos globales (window.TrajetInfos) si disponibles
       * - Met à jour les spans #distanceText et #durationText
       * - Met à jour les inputs hidden #reservation_distance et #reservation_duree
       */
      function afficherInfosCarte() {
        if (!window.TrajetInfos) return;

        const { distance, duree } = window.TrajetInfos;

        const distanceSpan = document.getElementById("distanceText");
        const durationSpan = document.getElementById("durationText");

        if (distanceSpan)
          distanceSpan.textContent = `${distance.toFixed(2)} km`;
        if (durationSpan)
          durationSpan.textContent = `${duree.toFixed(1)} minutes`;

        // 🆕 Remplir les champs hidden du formulaire dans l'onglet 1
        const inputDistance = document.getElementById("reservation_distance");
        const inputDuree = document.getElementById("reservation_duree");

        if (inputDistance) inputDistance.value = distance.toFixed(2);
        if (inputDuree) inputDuree.value = duree.toFixed(1);
      }

      // =========================================================================
      // ▶️ Étape 2 – Validation des champs et appel au backend
      // -------------------------------------------------------------------------
      // - Vérifie que départ/arrivée/arrêt (si activé) sont remplis
      // - Appelle /reservation/calculate-trip (POST) avec pickup/dropoff/stop/heure
      // - Met à jour :
      //    • window.TrajetInfos (distance/durée)
      //    • les champs hidden (distance/durée)
      //    • le récap visuel (#recapitulatif-trajet)
      //    • les prix par type de véhicule (.vehicle-price)
      //    • le bloc récapitulatif des prix (#recap_prix_list)
      // - Passe à l’onglet 2
      // =========================================================================
      if (goToVehicleBtn) {
        goToVehicleBtn.addEventListener("click", async () => {
          // Récupération des champs de l’onglet 1
          const pickup = document
            .getElementById("reservation_depart")
            ?.value.trim();
          const dropoff = document
            .getElementById("reservation_arrivee")
            ?.value.trim();
          const stop = document
            .getElementById("reservation_stopLieu")
            ?.value.trim();
          const stopEnabled =
            document.getElementById("reservation_Stop")?.checked;
          // Heure de la réservation (pour majoration nuit) — pas l'heure courante
          const heureInput = document.getElementById("reservation_heureDepart")?.value;
          const heure = heureInput ? parseInt(heureInput.split(":")[0], 10) : new Date().getHours();

          // ⚠️ Validation minimale des champs requis
          if (!pickup || !dropoff || (stopEnabled && !stop)) {
            alert(
              "Merci de remplir tous les champs requis avant de continuer."
            );
            return;
          }

          try {
            // Appel au backend pour calculer le trajet et les tarifs
            // Espace abonné : sa propre adresse de calcul (sa grille de prix, D-103) ; sinon le site public
            const calculUrl = document.querySelector("form[data-calcul-url]")?.dataset.calculUrl || "/reservation/calculate-trip";
            const res = await fetch(calculUrl, {
              method: "POST",
              headers: { "Content-Type": "application/json" },
              body: JSON.stringify({
                pickup,
                dropoff,
                stopEnabled,
                stop,
                heure,
              }),
            });

            const data = await res.json();

            // ✅ Vérifie que la réponse contient bien distance et durée
            if (data.distance_km && data.duration_min) {
              // 📦 Stockage global pour réutilisation (ex : affichage sous la carte)
              window.TrajetInfos = {
                distance: data.distance_km,
                duree: data.duration_min,
                prix: data.prix,
              };

              // 📝 Remplissage des champs cachés pour soumission finale
              document.getElementById("reservation_duree").value =
                data.duration_min.toFixed(1);
              document.getElementById("reservation_distance").value =
                data.distance_km.toFixed(2);

              // 🖼️ Récapitulatif visuel (distance/durée) — optionnel si l'élément existe
              const recapTrajet = document.getElementById("recapitulatif-trajet");
              if (recapTrajet) {
                recapTrajet.innerHTML = `
                  <div><strong>Distance estimée :</strong> ${data.distance_km} km</div>
                  <div><strong>Durée estimée :</strong> ${data.duration_min} minutes</div>
                `;
              }

              // ➕ Mise à jour des infos sous la carte (spans + inputs hidden)
              afficherInfosCarte();

              // 💶 Affichage des prix par type de véhicule dans les cartes
              const prixVehicules = data.prix;
              document.querySelectorAll(".vehicle-price").forEach((el) => {
                const type = el.dataset.type;
                if (prixVehicules[type]?.prix_total) {
                  el.textContent = `Prix : ${prixVehicules[
                    type
                  ].prix_total.toFixed(2)} €`;
                } else {
                  el.textContent = "Prix indisponible";
                }
              });

              // 🧾 Bloc récapitulatif des prix (liste en dessous)
              const recapPrixBlock = document.getElementById("recap_prix_list");
              if (recapPrixBlock) {
                recapPrixBlock.innerHTML = "";

                // Libellés dynamiques depuis les données BDD exposées par Twig
                const vehicleLabels = {};
                (window.ZenCarVehicles || []).forEach((v) => {
                  vehicleLabels[v.slug] = v.label;
                });

                Object.entries(data.prix || {}).forEach(([cat, prix]) => {
                  const label = vehicleLabels[cat] || cat;

                  recapPrixBlock.innerHTML += `
                    <div><strong>${label} :</strong> ${prix.prix_total} €${
                    prix.majoration_nuit ? " (nuit)" : ""
                  }</div>
                  `;
                });
              }

              // 🔄 Passage à l'étape suivante (onglet 2)
              window.UI.unlockTab(1);
              window.UI.switchToTab("tab2");
            } else {
              console.error("Réponse incomplète ou invalide :", data);
            }
          } catch (error) {
            // Journalise l’erreur réseau/serveur pour diagnostic
            console.error("Erreur lors du calcul de trajet :", error);
          }
        });
      }

      // =========================================================================
      // ▶️ Étape 3 – Résumé final de la réservation
      // -------------------------------------------------------------------------
      // - Vérifie qu’un véhicule est sélectionné
      // - Récupère les infos des champs et les insère dans le récap final
      // - Passe à l’onglet 3
      // =========================================================================
      if (nextBtn) {
        nextBtn.addEventListener("click", async () => {
          const type = document.getElementById("reservation_typeVehicule")?.value;

          // ⚠️ Empêche d’aller au récap sans avoir choisi un véhicule
          if (!type) {
            alert("Merci de sélectionner un véhicule.");
            return;
          }

          // 🧾 Injection des infos dans le récapitulatif final (onglet 3)
          // Une valeur vide masque la ligne (arrêt non coché, pas de siège bébé…)
          const val = (id) => document.getElementById(id)?.value?.trim() || "";
          const set = window.Reservation.setRecap;
          const formEl = document.querySelector("form");
          const isAdmin = formEl?.dataset.adminMode === "phone";

          set("recap_depart", val("reservation_depart"));
          set("recap_arrivee", val("reservation_arrivee"));
          set("recap_stop",
            document.getElementById("reservation_Stop")?.checked ? val("reservation_stopLieu") : "");
          set("recap_siege",
            document.getElementById("reservation_siegeBebe")?.checked ? "Oui" : "");
          const vehicule = (window.ZenCarVehicles || []).find((v) => v.slug === type);
          set("recap_type", vehicule?.label || type);

          // 📅 Date & Heure (« Immédiat » côté public si l’utilisateur n’a pas choisi « Plus tard »)
          const dateVal  = val("reservation_dateDepart");
          const heureVal = val("reservation_heureDepart");
          const immediat = !isAdmin && document.getElementById("immediateBtn")?.classList.contains("active");
          if (immediat) {
            set("recap_date", "Immédiat");
          } else if (dateVal && heureVal) {
            const [y, m, d] = dateVal.split("-");
            set("recap_date", `${d}/${m}/${y} à ${heureVal}`);
          } else {
            set("recap_date", "");
          }

          // 📏 Distance & Durée
          const ti = window.TrajetInfos;
          set("recap_distance", ti ? `${ti.distance.toFixed(2)} km` : "");
          set("recap_duree", ti ? `${Math.round(ti.duree)} min` : "");

          // 💶 Prix du véhicule sélectionné
          const p = ti?.prix?.[type];
          set("recap_prix_selected",
            p ? `${parseFloat(p.prix_total).toFixed(2)} €${p.majoration_nuit ? " ✦ tarif nuit" : ""}` : "");

          // 🛎️ Saisie admin (réservation par téléphone) : pas de sauvegarde AJAX,
          // la réservation est créée à l’envoi du formulaire de l’onglet 3.
          if (isAdmin) {
            window.UI.unlockTab(2);
            window.UI.switchToTab("tab3");
            return;
          }

          // 💾 Sauvegarde AJAX de la réservation pour obtenir l’ID
          try {
            const formData = new FormData(formEl);
            const saveResp = await fetch("/reservation", {
              method: "POST",
              headers: { "X-Requested-With": "XMLHttpRequest" },
              body: formData,
            });
            const saved = await saveResp.json();
            if (!saveResp.ok || saved.error) {
              alert(saved.error || "Erreur lors de la création de la réservation. Veuillez réessayer.");
              return;
            }
            if (saved.id) {
              const confirmBtn = document.getElementById("confirmReservationBtn");
              if (confirmBtn) confirmBtn.dataset.reservationId = String(saved.id);
              // Prix recalculé par le serveur : c'est celui-ci qui est enregistré, on l'affiche (audit #1)
              if (typeof saved.prix === "number") {
                const nuit = ti?.prix?.[type]?.majoration_nuit;
                set("recap_prix_selected", `${saved.prix.toFixed(2)} €${nuit ? " ✦ tarif nuit" : ""}`);
              }
              if (typeof saved.distance_km === "number") set("recap_distance", `${saved.distance_km.toFixed(2)} km`);
              if (typeof saved.duree_min === "number") set("recap_duree", `${Math.round(saved.duree_min)} min`);
            } else {
              alert("Erreur : impossible de créer la réservation.");
              return;
            }
          } catch (err) {
            console.error("Impossible de sauvegarder la réservation :", err);
            alert("Erreur réseau lors de la création de la réservation.");
            return;
          }

          // 🔄 Passage à l’onglet final (onglet 3)
          window.UI.unlockTab(2);
          window.UI.switchToTab("tab3");
        });
      }
    },
  };
})();
