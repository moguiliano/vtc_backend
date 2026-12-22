# Roadmap ZenCar

> Règle : **3 objectifs « En cours » maximum.** Une nouvelle idée va dans « En attente », jamais directement en cours.

## 🔥 En cours (3 max)

| # | Objectif | Chantier | Branche | Prochaine étape |
|---|---|---|---|---|
| 1 | Facturation (factures + fiche société) | 🧩 Fonctionnalités | `feature/facturation` | En prod depuis le 2026-11-15 ; prochaine étape : « brouillon → émise » (D-001, D-003) |
| 2 | Campagne Google Ads — optimisation à 12 €/jour | 📣 Marketing | `docs/optimisation-ads-2026-11-22` | Voir `docs/marketing/optimisation-ads-2026-11-22.md` ; décisions D-049 à D-053, D-057, D-058 à trancher. *À mettre à jour par la discussion Ads (dernier point : 2026-11-22).* |

## 🏗️ Plateforme multi-entreprises (D-011 à D-021) — ordre décidé (D-020, modifié par D-072 : abonnés avant collaborateurs)

0. [x] **Fondation** (PR #12, **en prod le 2026-11-23**) : entité Entreprise ; réservations, factures (numérotation par entreprise), société, grille de prix, forfaits, messages, appels rattachés à une entreprise ; briques `EntrepriseCourante`, `ReservationCreator`, `PdfGenerator`, `Tarification`. **Pas encore fait** (prévu aux étapes 2 à 4) : filtrer les listes admin par entreprise, entreprise de l'utilisateur connecté, état de l'abonné
1. **Facturation** → mise en prod **avant** la fondation (modification du 2026-11-15) ; sera rattachée à l'entreprise n°1 à l'étape 0
2. [x] **Régulateur** (D-013, D-021, D-064 à D-071, PR #15 et #16, **en prod le 2026-11-23**) : compte créé dans « Administrateurs » (2 droits : Super Admin / Régulateur) ; menus interdits fermés même en tapant l'adresse ; factures en lecture seule ; champ « Chauffeur retenu » et trace « Modifiée par / le » ; messages reçus visibles. `ROLE_REGULATEUR`, voit tout sur les courses de SIMPLICI CAB, ne touche ni aux tarifs, ni à « Ma société », ni aux comptes, ni à la création de factures ; partage en 2 temps sur WhatsApp et Telegram : annonce groupe (zone approximative, date/heure, véhicule, prix chauffeur seul) → réponses avec temps d'approche → le régulateur choisit → course complète en message privé au chauffeur retenu
3. [ ] **Collaborateurs** (après les Espaces abonnés, D-072) (D-018, D-019) : comptes établissements de SIMPLICI CAB, forfaits propres + remise %, paiement « sur le compte » (facture mensuelle) ou par le passager, au choix par commande
4. [ ] 🔨 **Espaces abonnés — en cours** (fait avant les Collaborateurs, D-072 ; branche `feature/espaces-abonnes`) (D-011 à D-017, D-059) : 2 types d'abonnés, **chauffeur indépendant** et **dispatcheur** (= chauffeur indépendant + « Partager la course » sur WhatsApp, Telegram, SMS et partage) ; outil de gestion, 1 compte par abonné, saisie société une fois puis validation super-admin (rien d'accessible avant), états en attente / actif / lecture seule, paiement manuel, catégories communes + prix propres, bons et factures à son nom avec sa numérotation. Prix (D-022) : 10 € TTC / mois chauffeur, 30 € TTC / mois dispatcheur, 1 mois d'essai, paiement mensuel
   - Découpage (D-073 ; ordre modifié par D-085 : 3 « ses prix » avant 2 « ses courses ») : [x] 1. compte et porte d'entrée (inscription `/espace/inscription`, connexion, « Ma société » puis validation, menu « Abonnés », cloisonnement — **en prod le 2026-11-25** (PR #18), 1 migration) · [x] 2a. ses courses (« Nouvelle course » + « Mes courses », D-097 à D-103 — **en prod le 2026-11-25**, PR #22) · [x] 2b. courses reçues (D-100 à D-107 : guichet, statut chauffeur synchronisé, alerte « retiré » — **en prod le 2026-11-25**, PR #23) · [x] 3. ses prix (`/espace/mes-prix`, D-087 à D-096 — **en prod le 2026-11-25**, PR #21) · [ ] 4. ses bons et factures · [ ] 5. Partager la course (dispatcheur) · [ ] 6. fin d'essai / actif / lecture seule
   - **Reste à faire** (point du 2026-11-25, ordre conseillé) : 1) ~~« Mot de passe oublié » et EasyAdmin en français~~ → fait et en prod (D-108, D-109, PR #24 ; correctif 403 « Grille de prix » PR #25), reste à configurer l'adresse d'envoi des e-mails en prod (`MAILER_DSN`) ; 2) étape 4 bons et factures à son nom (module factorisé D-088 ; D-001/D-003 brouillon → émise et D-002 TVA à trancher) ; 3) étape 6 fin d'essai automatique, suivi des paiements, facture d'abonnement ZenCAR → abonné ; 4) étape 5 Partager pour le dispatcheur (+ peut-il confier une course à un abonné ?) ; 5) CGV d'abonnement et RGPD (ZenCAR sous-traitant des données clients des abonnés), à valider par un professionnel ; 6) test complet sur un vrai téléphone.
   - Abonnés = futurs chauffeurs de ZenCAR (D-079) : [x] **A** « Chauffeur retenu » choisi parmi les abonnés validés (texte libre gardé, filtre « Abonné retenu », D-083 — **en prod le 2026-11-25**, PR #20) · [ ] plus tard **C** bourse aux courses (revoir D-011, sous-traitance, assurance, facturation)

## 🧭 Gestion des réservations — plan de refonte (avis « dev senior » du Pilote, 2026-12-20)

> Constat : fondations saines (cloisonnement par entreprise via `EntrepriseFilter`, logique dans des services testés, rôles hiérarchisés, liens protégés par jeton). Mais l'admin est un outil pour **modifier des données**, pas pour **gérer l'activité** : il doit répondre à « qu'est-ce que je dois faire maintenant ? ».
> Ordre conseillé : phase 1 puis phase 2 (= la « gestion des réservations plus complète » demandée en priorité), puis phase 3, puis phase 4. Chaque phase : questions une par une, plan, puis code, dans sa propre discussion et sa propre branche.

**Phase 1 — Remise à niveau (1 à 2 jours)**
- [ ] Liste des réservations triée par **date de course** (aujourd'hui : par ID, ordre de saisie)
- [ ] Onglets rapides : **Aujourd'hui / Demain / À attribuer / En cours / Terminées**
- [ ] Filtres : statut, date de course, véhicule, mode de règlement (aujourd'hui : seulement « Abonné retenu » et « Statut chauffeur »)
- [ ] Liste allégée et lisible sur téléphone (aujourd'hui 13 colonnes, dont un texte long)
- [x] Choix « Véhicule » lus depuis `VehicleCategory` (`fix/factures-admin`, 2026-12-01) — **à mettre en prod**
- [x] 🔴 Connexion admin : `enable_csrf` (`fix/factures-admin`) + limite de tentatives admin et espace (`fix/securite-anti-abus`, 2026-12-23) — **à mettre en prod**
- [ ] 🔴 Mettre en prod les corrections de l'audit : file de 7 branches locales à pousser **dans l'ordre** (voir « Audit du 2026-11-30 » ci-dessous). La 1ʳᵉ, `fix/factures-admin`, corrige aussi « Consulter » → « Créer une facture » en 404 (signalé le 2026-12-22) et la fiche d'une facture liée à une réservation en 500.

**Audit du 2026-11-30** (`docs/audit-2026-11-30.md`) — état au 2026-12-23
- Corrigé, **à pousser puis mettre en prod, dans cet ordre** (chaque branche part de la précédente) :
  1. [x] `fix/factures-admin` : fiche facture 500 (#28), « Créer une facture » 404 (#32), CSRF admin (#5), véhicules lus en base (#23), badge lisible (#31)
  2. [x] `fix/securite-anti-abus` : codes SMS (pays D-110, 5 / heure / IP, vérifiés côté serveur) (#2), limite d'essais de connexion (#4), réservation rapide réservée à l'équipe (D-111, #6), calcul de trajet sans commission + limite (#9), erreur technique masquée (#15 en partie) — **nouveau paquet : `composer install`**
  3. [x] `fix/prix-serveur` : prix, distance et durée recalculés par le serveur (#1)
  4. [x] `fix/reservations-fantomes` : réservation créée seulement à la confirmation (D-112, #7, #29) ; anciens fantômes gardés (D-113)
  5. [x] `chore/maj-bibliotheques` : Symfony 7.2.9, EasyAdmin 4.29, dompdf 3.1.6, Twig 3.32 (#3, partie sans risque) — **`composer install`**
  6. [x] `fix/page-taxi-tarif` : page Taxi sans promesse de prix fixe (#10)
  7. [x] `docs/rattrapage-2026-12-23` : cette documentation (audit, journaux, décisions D-033 à D-058)
- À faire **par toi** : Twilio « Geo permissions » = France + voisins (D-110) et vérifier que le compte Twilio est actif ; forcer HTTPS chez Infomaniak (#8) ; restreindre la clé HERE au domaine (#14) ; adresse d'envoi e-mail + `MAILER_DSN` ; comptable : mentions B2B et trajet sur la facture (#33, avec D-002)
- [ ] 🟠 Symfony 7.2 → 7.4 (version longue durée) : les 104 failles restantes sont toutes dans Symfony 7.2 (#3) — chantier à part
- [ ] 🟡 Image d'accueil 2,4 Mo (#11), pages 404/500 en anglais (#12), formulaire de contact sans anti-spam (#13), code SMS stocké en clair (#15), CSP, `json_encode|raw`, prix en dur dans 2 descriptions, prix avec point, `robots.txt`, `/success` en double, fichiers oubliés, `npm audit`, inscription abonné sans limite (#17 à #26)
- [ ] 🧹 Données de test en prod : réservation n° 617 « TEST AUDIT » (annulée) et facture FAC-2026-0009 (avoir quand D-001 sera fait)

**Phase 2 — Outil de dispatch (environ 1 semaine)**
- [ ] **Tableau de bord** (reprend le « Tableau de bord régulateur », D-070) : courses du jour et du lendemain, courses sans chauffeur retenu (à dispatcher en priorité) avec un bouton « Partager » par ligne, chiffre d'affaires et commissions de la semaine
- [ ] **Planning** vue jour / semaine, façon agenda
- [ ] **Statuts encadrés** (D-005, D-010 ; les 7 statuts de `ReservationStatus` existent déjà, confirmation auto en place) (composant Symfony Workflow) : boutons « Assigner », « Arrivé », « À bord », « Terminer », « Annuler » ; transitions impossibles refusées (ex. Annulée → Client à bord) ; heure enregistrée à chaque étape
- [ ] **Journal des actions** par réservation : qui a fait quoi, et quand (aujourd'hui seulement « Modifiée par / le »)

**Phase 3 — Les données qui font gagner de l'argent**
- [ ] **Fiche client** (retrouvée par le téléphone E.164) : historique des courses, notes, fidélité, remise retour (D-026). Aujourd'hui prénom et téléphone sont recopiés sur chaque réservation.
- [ ] **Fiche chauffeur** : véhicule, documents avec date d'expiration (carte VTC, assurance), **relevé mensuel des commissions**. Aujourd'hui 3 notions de chauffeur : `chauffeurRetenu` (texte libre), `abonneRetenu`, `statutChauffeur`.

**Phase 4 — Automatisation et fiabilité**
- [ ] Rappel SMS la veille de la course
- [ ] Export comptable (CSV)
- [ ] Tests PHPUnit de `PhoneNormalizerService` et du Mailer, et tests automatiques sur les droits (ex. « le régulateur ne peut pas ouvrir telle page ») : aujourd'hui seuls le calcul de prix et la création de réservation sont testés

## ⏳ En attente

### 🧩 Fonctionnalités
- [ ] **Partager la course, suite** (idées gardées de D-028) : lien GPS Waze/Maps dans le partage complet ; trace des envois (« Remerciement envoyé le… ») ;
  ~~champ « chauffeur assigné »~~ → fait avec le Régulateur (« Chauffeur retenu », D-067)
- [ ] **Facture brouillon → émise** (D-001, D-003) — branche `feature/facturation-emission` :
  statut brouillon/émise, bouton « Émettre », facture verrouillée une fois émise,
  numéro `FAC-AAAA-0001` attribué à l'émission (pas à la création), avoir pour corriger une facture émise
- [ ] TVA des factures : en attente de la réponse du comptable (D-002)
- [ ] Service Mailer : confirmation client, notification admin, accusé contact
- [ ] Séparer prénom / nom sur `User` (`getFirstname()` manquant dans SmsNotifier — à vérifier)
- [x] Supprimer les données de test fictives dans `ReservationController` (fallback « Karim ») — vérifié à l'audit du 2026-11-30 : n'existe plus
- [ ] Page À propos
- [x] Fiche détail d'une facture (`/admin/facture/{id}`) en erreur 500 — en prod pour toute facture liée à une réservation (champ « Réservation liée ») ; corrigé avec le bouton « Créer une facture » de la fiche réservation (404) dans `fix/factures-admin` (2026-12-01), **à mettre en prod**
- [x] Admin, sécurité et affichage (audit #5, #23, #31 ; branche `fix/factures-admin`, **à mettre en prod**) : jetons CSRF vérifiés sur la connexion admin, « Changer mon mot de passe », la réservation rapide et « Marquer lu / non lu » ; liste des véhicules du formulaire réservation lue en base ; badges de statut lisibles (couleur du texte automatique). Reste #4 (limite d'essais de connexion : demande d'ajouter `symfony/rate-limiter`, donc un `composer install` en prod).
- [x] Route `/reservation/{id}/confirm` déclarée deux fois : copie de `HomeController` retirée, puis la route remplacée par `/reservation/confirmer` (`fix/securite-anti-abus`, `fix/reservations-fantomes`, 2026-12-23) — **à mettre en prod**

### 🗄️ Données
- [ ] `PricingRule` (majoration nuit, commission) en BDD au lieu de `services.yaml`
- [ ] `SiteSettings` (téléphone, textes SMS…) en BDD — **commencé** : la table existe avec la note et le nombre d'avis Google (D-009)
- [ ] `GuestInfo` : sortir le JSON `guestInfo` de `Reservation`

### ⚛️ React — en pause (décision du 2026-11-13)
- [ ] Reprendre la migration React (`feature/react`) : ux-react installé, premier vrai composant à écrire (c'est toi qui codes)
- [ ] Nettoyer `assets/styles/app.css` (thème sombre en cours, non commité, erreurs CSS)
- [ ] Remplacer `public/js/reservation.js` (vanilla) par des composants React, étape par étape
  (attention : il sert aussi à la page admin « réservation téléphone », mode `data-admin-mode="phone"`)

### 📣 Marketing / SEO
- [ ] Compléter le footer (mentions légales, RGPD, liens, téléphone)
- [x] Remplacer les 3 avis statiques par la vraie note Google (D-009) — `feature/marketing`, 2026-11-15 : note + nombre d'avis modifiables dans EasyAdmin > Avis Google (table `site_settings`, migration jouée en prod avec les mises en prod suivantes)
- [x] Urgences de la priorisation marketing (2026-11-15, `feature/marketing`) : promesses « taxi agréé », « plateforme », photo, horaires et zone des données structurées, FAQ seniors « non remboursé », bannière cookies + Consent Mode v2 (GTM chargé seulement après accord)

### 🚀 Infra
- [x] 🔴 **Confidentialité** (2026-11-16, PR #6, en prod depuis les mises en prod de novembre) : bon de commande PDF et page de succès protégés par un jeton secret dans le lien (`?t=…`, `App\Service\ReservationAccess`) ; confirmation (`/reservation/{id}/confirm`) acceptée seulement depuis le navigateur qui a créé la réservation ; l'admin et le régulateur gardent l'accès libre. Les anciens liens sans jeton ne marchent plus (sauf pour l'admin).
- [x] Sécurité : code SMS vérifié côté serveur et lié à la réservation, pays limités, 5 codes / heure / IP (`fix/securite-anti-abus`, 2026-12-23, D-110) — **à mettre en prod**
- [ ] Mettre Git à jour (`brew install git`, version actuelle 2.15 de 2017)
- [ ] **Aligner la base de prod sur le code** : `doctrine:schema:update --dump-sql` montre 7 retouches (champs NULL/NOT NULL, 2 index sur `verification_code`).
  Vérifier d'abord en local la taille du champ `verification_code.code` (VARCHAR(6) alors que le code OTP est hashé ?), puis écrire une vraie migration.
- [x] Sécurité : `/reservation/calculate-trip` ne renvoie plus que le prix, 60 calculs / heure / IP (`fix/securite-anti-abus`, 2026-12-23) — **à mettre en prod**
- [ ] Vérifier que le `.env` local ne pointe pas vers la base de prod (seul `.env.local` doit définir la base locale)

## ✅ Terminé (récent)
- 2026-11-25 — **Mise en prod** de « Courses reçues » (PR #23) : courses confiées aux abonnés, statut chauffeur synchronisé, alerte retrait ; 1 migration
- 2026-11-25 — **Mise en prod** de « Nouvelle course » et « Mes courses » des abonnés (PR #22), sans migration
- 2026-11-25 — **Mise en prod** de « Mes prix » des abonnés, espace en EasyAdmin, grille de prix simplifiée + simulateur sans carte (PR #21) ; 1 migration
- 2026-11-25 — **Mise en prod** de « Abonné retenu » dans Partager la course + filtre (PR #20) ; 1 migration
- 2026-11-25 — **Mise en prod** de la page « Espace chauffeurs pro » `/chauffeurs-vtc` + lien en pied de page (PR #19)
- 2026-11-25 — **Mise en prod** des espaces abonnés, étape 1 (PR #18) : inscription `/espace/inscription`, « Ma société », menu « Abonnés », cloisonnement par entreprise ; 1 migration
- 2026-11-23 — **Mise en prod** de la fondation « Entreprise » (PR #12) : 7 migrations, prix et données inchangés, nouveau menu « Grille de prix »
- 2026-11-17 — **Mise en prod** de « Partager la course » (PR #7, D-023 à D-031 : partage complet / partiel / client, SMS-WhatsApp-Copier, commission enregistrée, sous-menu Messages avec catégories et modèles) et de la réservation par téléphone avec date passée (PR #8, D-032), migration comprise ; vérifiées en ligne le 2026-11-19
- 2026-11-15 — **Mise en prod** des corrections d'affichage (PR #3) : champs vides masqués (récap + fiche admin), zoom mobile, débordement mobile, marge de la carte
- 2026-11-13 — **Mise en prod** de la réservation admin par téléphone + registre des migrations réparé + mode debug coupé en prod
- 2026-11-13 — Procédure de déploiement Infomaniak (`docs/deploiement.md`), testée en vrai
- 2026-11-13 — Réservation admin par téléphone (PR #1)
- 2026-11-10 — Organisation : Pilote + sections, dossier `docs/`, branches Facturation / React séparées
- 2026-11 — Retrait AssetMapper et Turbo, Webpack Encore seul outil JS
- 2026-11 — `createdAt` éditable sur les réservations, bon de commande horodaté
- 2026 — Pages SEO (aéroport, gare, calanques, seniors), OG + JSON-LD, sitemap, Forfaits VTC en BDD, login admin sécurisé
