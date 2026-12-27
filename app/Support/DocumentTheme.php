<?php

namespace App\Support;

use App\Models\Boutique;

class DocumentTheme
{
    public const MODELS = [
        'default' => [
            'id' => 'default',
            'name' => 'Classique MalCom',
            'short_name' => 'Classique',
            'badge' => 'Modèle par défaut',
            'description' => 'Présentation corporate épurée avec lignes horizontales fines, bloc marque à gauche et informations document à droite.',
            'primary' => '#0f172a',
            'secondary' => '#4f46e5',
            'accent_bg' => '#f8fafc',
            'is_default' => true,
            'font_family' => "'DejaVu Sans', Helvetica, Arial, sans-serif",
            'default_sig_client' => 'Pour le Client (Bon pour accord & Réception)',
            'default_sig_boutique' => 'Pour la Boutique (Cachet & Signature)',
        ],
        'carnet_uemoa' => [
            'id' => 'carnet_uemoa',
            'name' => 'Carnet Facturier UEMOA',
            'short_name' => 'Carnet UEMOA',
            'badge' => 'Souche Commerciale',
            'description' => 'Reproduction fidèle du facturier commercial ouest-africain : cartouche arrondi bleu, sigle ovale, numéro tampon rouge, lignes pointillées et grille encadrée avec montant en lettres.',
            'primary' => '#0b4ea2',
            'secondary' => '#c81e1e',
            'accent_bg' => '#eef5fd',
            'is_default' => false,
            'font_family' => "'DejaVu Sans', Helvetica, Arial, sans-serif",
            'default_sig_client' => 'POUR ACQUIT',
            'default_sig_boutique' => 'LE FOURNISSEUR',
        ],
        'corporate_bandeau' => [
            'id' => 'corporate_bandeau',
            'name' => 'Zoho Modern & Bandeau KPI',
            'short_name' => 'Zoho Modern',
            'badge' => 'Style Zoho / QuickBooks',
            'description' => 'Bandeau supérieur coloré avec encadré KPI du montant net, ruban horizontal de métadonnées, cartes à liseré latéral et tableau à en-tête plein.',
            'primary' => '#1e3a8a',
            'secondary' => '#0284c7',
            'accent_bg' => '#eff6ff',
            'is_default' => false,
            'font_family' => "'DejaVu Sans', Helvetica, Arial, sans-serif",
            'default_sig_client' => 'Signature Client / Réception',
            'default_sig_boutique' => 'Direction / Service Facturation',
        ],
        'minimal_swiss' => [
            'id' => 'minimal_swiss',
            'name' => 'Pennylane Fenêtre Droite',
            'short_name' => 'Pennylane',
            'badge' => 'Style Pennylane / Factur-X',
            'description' => 'Liseré vertical gauche, références & RIB à gauche, destinataire en carte enveloppe à droite, grands espaces blancs et filets fins.',
            'primary' => '#18181b',
            'secondary' => '#4f46e5',
            'accent_bg' => '#f4f4f5',
            'is_default' => false,
            'font_family' => "'DejaVu Sans', Helvetica, Arial, sans-serif",
            'default_sig_client' => 'Bon pour accord — Client',
            'default_sig_boutique' => 'Cachet & Signature Émetteur',
        ],
        'industriel_grille' => [
            'id' => 'industriel_grille',
            'name' => 'Sage 100 & Grille B2B',
            'short_name' => 'Sage 100 B2B',
            'badge' => 'Style Sage 100 / Dolibarr',
            'description' => 'Double cadre Émetteur/Client, barre grille de métadonnées, tableau intégralement quadrillé, totaux encadrés et triple cadre de visas.',
            'primary' => '#0f172a',
            'secondary' => '#0f766e',
            'accent_bg' => '#f0fdfa',
            'is_default' => false,
            'font_family' => "'DejaVu Sans', Helvetica, Arial, sans-serif",
            'default_sig_client' => 'Visa Client / Réceptionnaire',
            'default_sig_boutique' => 'Visa Magasin / Expéditeur',
        ],
        'prestige_or' => [
            'id' => 'prestige_or',
            'name' => 'Odoo Prestige Centré',
            'short_name' => 'Odoo Prestige',
            'badge' => 'Style Odoo Boxed',
            'description' => 'Blason monogramme centré en typographie Serif, double filet ornemental, ruban titre encadré et cartouches symétriques.',
            'primary' => '#1c1917',
            'secondary' => '#b45309',
            'accent_bg' => '#fffbeb',
            'is_default' => false,
            'font_family' => "'DejaVu Serif', Georgia, serif",
            'default_sig_client' => 'Pour le Client',
            'default_sig_boutique' => 'La Direction Générale',
        ],
        'dima_distribution' => [
            'id' => 'dima_distribution',
            'name' => 'Distribution & Négoce',
            'short_name' => 'Distribution',
            'badge' => 'Format Distribution 6 col.',
            'description' => 'Mise en page distribution haute densité (jusqu\'à 45 articles par facture sur 1 page, suite sur facture liée) : slogan visible, client centré, 6 colonnes (N°, Réf., Désignation, Qté, P.U., Montant) et triple visa (POUR ACQUIT / LE RÉCEPTIONNEUR / LE FOURNISSEUR).',
            'primary' => '#111827',
            'secondary' => '#1e40af',
            'accent_bg' => '#f8fafc',
            'is_default' => false,
            'font_family' => "'DejaVu Sans', Helvetica, Arial, sans-serif",
            'default_sig_client' => 'POUR ACQUIT',
            'default_sig_middle' => 'LE RÉCEPTIONNEUR',
            'default_sig_boutique' => 'LE FOURNISSEUR',
        ],
    ];

    /**
     * Retourne le catalogue des 6 modèles documentaires pour l'API et le frontend.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function catalog(): array
    {
        return array_values(self::MODELS);
    }

    /**
     * Vérifie si un identifiant de modèle existe.
     */
    public static function normalizeModele(?string $modele): string
    {
        $key = trim((string) $modele);
        return array_key_exists($key, self::MODELS) ? $key : 'default';
    }

    /**
     * Génère un sigle court à partir du nom de la boutique (ex: "Electronic Shop 2" -> "E.S2").
     */
    public static function autoSigle(?string $nom): string
    {
        $clean = trim((string) $nom);
        if ($clean === '') {
            return 'MB';
        }

        $parts = preg_split('/[\s\-_]+/u', $clean) ?: [];
        $stopWords = ['DE', 'DU', 'DES', 'LA', 'LE', 'LES', 'ET', 'EN', 'AU', 'AUX', 'D', 'L'];
        $letters = [];
        $digits = '';

        foreach ($parts as $part) {
            $upper = mb_strtoupper(trim($part), 'UTF-8');
            if ($upper === '' || in_array($upper, $stopWords, true)) {
                continue;
            }
            if (ctype_digit($upper)) {
                $digits .= $upper;
                continue;
            }
            if (count($letters) < 3) {
                $letters[] = mb_substr($upper, 0, 1, 'UTF-8');
            }
        }

        if (empty($letters)) {
            return mb_strtoupper(mb_substr($clean, 0, 3, 'UTF-8'), 'UTF-8');
        }

        $sigle = implode('.', $letters);
        if ($digits !== '') {
            $sigle .= $digits;
        }
        return $sigle;
    }

    /**
     * Éclaircit une couleur hexadécimale en la mélangeant avec du blanc pour générer un fond harmonieux.
     */
    public static function tintHex(string $hex, float $whiteRatio = 0.93): string
    {
        $clean = ltrim(trim($hex), '#');
        if (strlen($clean) === 3 && ctype_xdigit($clean)) {
            $clean = $clean[0] . $clean[0] . $clean[1] . $clean[1] . $clean[2] . $clean[2];
        }
        if (strlen($clean) !== 6 || !ctype_xdigit($clean)) {
            return '#f8fafc';
        }
        $ratio = max(0.0, min(1.0, $whiteRatio));
        $r = (int) round(hexdec(substr($clean, 0, 2)) * (1 - $ratio) + 255 * $ratio);
        $g = (int) round(hexdec(substr($clean, 2, 2)) * (1 - $ratio) + 255 * $ratio);
        $b = (int) round(hexdec(substr($clean, 4, 2)) * (1 - $ratio) + 255 * $ratio);
        return sprintf('#%02x%02x%02x', $r, $g, $b);
    }

    /**
     * Construit le thème complet et les métadonnées dynamiques pour la boutique active.
     *
     * @param  array<string, mixed>  $configOverride
     * @return array<string, mixed>
     */
    public static function fromBoutique(?Boutique $boutique, ?string $overrideModele = null, array $configOverride = []): array
    {
        $rawConfig = [];
        if ($boutique && is_array($boutique->facture_config)) {
            $rawConfig = $boutique->facture_config;
        }
        $config = array_merge($rawConfig, array_filter($configOverride, fn ($v) => $v !== null));

        $savedModele = self::normalizeModele($boutique?->modele_facture ?? 'default');
        $modele = self::normalizeModele($overrideModele ?: $savedModele);
        $meta = self::MODELS[$modele];

        $palettes = is_array($config['palette_par_modele'] ?? null) ? $config['palette_par_modele'] : [];
        $modelPalette = is_array($palettes[$modele] ?? null) ? $palettes[$modele] : [];

        $utiliserCouleursModele = array_key_exists('utiliser_couleurs_modele', $config)
            ? (bool) $config['utiliser_couleurs_modele']
            : ($modele !== 'default' && empty($modelPalette));

        $overridePrimary = trim((string) ($configOverride['couleur_principale'] ?? ''));
        $overrideSecondary = trim((string) ($configOverride['couleur_secondaire'] ?? ''));
        $palettePrimary = trim((string) ($modelPalette['primary'] ?? ''));
        $paletteSecondary = trim((string) ($modelPalette['secondary'] ?? ''));
        $isActiveSavedModel = ($overrideModele === null || self::normalizeModele($overrideModele) === $savedModele);

        if ($overridePrimary !== '') {
            $primary = $overridePrimary;
        } elseif ($palettePrimary !== '') {
            $primary = $palettePrimary;
        } elseif ($isActiveSavedModel && ($modele === 'default' || !$utiliserCouleursModele) && !empty($boutique?->couleur_principale)) {
            $primary = (string) $boutique->couleur_principale;
        } else {
            $primary = $meta['primary'];
        }

        if ($overrideSecondary !== '') {
            $secondary = $overrideSecondary;
        } elseif ($paletteSecondary !== '') {
            $secondary = $paletteSecondary;
        } elseif ($isActiveSavedModel && ($modele === 'default' || !$utiliserCouleursModele) && !empty($boutique?->couleur_secondaire)) {
            $secondary = (string) $boutique->couleur_secondaire;
        } else {
            $secondary = $meta['secondary'];
        }

        $accentBg = (strtolower($primary) === strtolower($meta['primary']))
            ? $meta['accent_bg']
            : self::tintHex($primary, 0.93);

        $nom = trim((string) ($boutique?->nom ?? 'MA BOUTIQUE'));
        $sigle = trim((string) ($config['sigle'] ?? ''));
        if ($sigle === '') {
            $sigle = self::autoSigle($nom);
        }

        $natureName = null;
        if ($boutique && $boutique->relationLoaded('nature') && $boutique->nature) {
            $natureName = $boutique->nature->name;
        }

        $slogan = trim((string) ($config['slogan'] ?? ''));
        if ($slogan === '') {
            $slogan = trim((string) ($boutique?->description_facture ?? ''));
        }
        if ($slogan === '') {
            $slogan = $natureName
                ? "COMMERCE & DISTRIBUTION — {$natureName}"
                : 'COMMERCE GÉNÉRAL & DISTRIBUTION';
        }

        $adresse = trim((string) ($config['adresse_override'] ?? $boutique?->adresse ?? ''));
        $complementAdresse = trim((string) ($config['complement_adresse'] ?? ''));
        $tel1 = trim((string) ($config['telephone_override'] ?? $boutique?->telephone ?? ''));
        $tel2 = trim((string) ($config['telephone_secondaire'] ?? ''));
        $telephones = array_values(array_filter([$tel1, $tel2], fn ($v) => $v !== ''));
        $telephonesDisplay = !empty($telephones) ? implode(' / ', $telephones) : '';

        $villePays = trim((string) ($config['ville_pays'] ?? ''));
        if ($villePays === '') {
            $villePays = 'Bamako - Mali';
        }
        $villeParts = preg_split('/\s*[-,]\s*/', $villePays) ?: [];
        $ville = !empty($villeParts[0]) ? trim($villeParts[0]) : 'Bamako';

        $email = trim((string) ($boutique?->email ?? ''));
        $nif = trim((string) ($config['nif_override'] ?? $boutique?->nif ?? ''));
        $rccm = trim((string) ($config['rccm_override'] ?? $boutique?->rccm ?? ''));
        $compteBancaire = trim((string) ($config['compte_bancaire_override'] ?? $boutique?->compte_bancaire ?? ''));

        $fiscalParts = [];
        if ($rccm !== '') {
            $fiscalParts[] = 'RCCM : ' . $rccm;
        }
        if ($nif !== '') {
            $fiscalParts[] = 'NIF : ' . $nif;
        }
        if ($compteBancaire !== '') {
            $fiscalParts[] = 'Compt N° ' . $compteBancaire;
        }
        $fiscalLine = implode(' · ', $fiscalParts);

        $devise = trim((string) ($boutique?->devise ?? 'FCFA')) ?: 'FCFA';
        $format = strtoupper(trim((string) ($boutique?->format_facture ?? 'A4')));
        if (!in_array($format, ['A4', 'A5', '80MM'], true)) {
            $format = 'A4';
        }

        $rawConditions = trim((string) ($config['conditions_vente'] ?? ''));
        $rawFooter = trim((string) (
            array_key_exists('footer_facture', $config) && trim((string) $config['footer_facture']) !== ''
                ? $config['footer_facture']
                : ($boutique?->footer_facture ?? '')
        ));
        $conditionsVente = $rawConditions !== ''
            ? $rawConditions
            : ($rawFooter !== ''
                ? $rawFooter
                : "Les marchandises vendues ne sont ni reprises ni échangées après 48h. Propriété des biens réservée jusqu'au complet encaissement.");
        $footerFacture = $rawFooter !== '' ? $rawFooter : $conditionsVente;

        $taillePoliceEntete = round(max(6.5, min(16.0, (float) ($config['taille_police_entete'] ?? 8.0))), 1);
        $enteteEnGras = array_key_exists('entete_en_gras', $config)
            ? (bool) $config['entete_en_gras']
            : false;

        $taillePoliceClient = round(max(6.5, min(14.0, (float) ($config['taille_police_client'] ?? 8.0))), 1);
        $clientEnGras = array_key_exists('client_en_gras', $config)
            ? (bool) $config['client_en_gras']
            : true;

        $taillePoliceTableau = round(max(6.0, min(13.0, (float) ($config['taille_police_tableau'] ?? 8.0))), 1);
        $taillePoliceGenerale = round(max(7.0, min(12.0, (float) ($config['taille_police_generale'] ?? 8.5))), 1);
        $designationEnGras = array_key_exists('designation_en_gras', $config)
            ? (bool) $config['designation_en_gras']
            : true;
        $tableauEnGras = array_key_exists('tableau_en_gras', $config)
            ? (bool) $config['tableau_en_gras']
            : false;

        $taillePoliceTotaux = round(max(6.5, min(14.0, (float) ($config['taille_police_totaux'] ?? 8.5))), 1);
        $totauxEnGras = array_key_exists('totaux_en_gras', $config)
            ? (bool) $config['totaux_en_gras']
            : true;

        $taillePoliceSignatures = round(max(6.0, min(13.0, (float) ($config['taille_police_signatures'] ?? 7.5))), 1);
        $signaturesEnGras = array_key_exists('signatures_en_gras', $config)
            ? (bool) $config['signatures_en_gras']
            : true;

        $afficherMontantLettres = array_key_exists('afficher_montant_lettres', $config)
            ? (bool) $config['afficher_montant_lettres']
            : true;

        $afficherLignesVides = array_key_exists('afficher_lignes_vides', $config)
            ? (bool) $config['afficher_lignes_vides']
            : ($modele === 'carnet_uemoa');

        $nbLignesCarnet = max(4, min(20, (int) ($config['nb_lignes_carnet'] ?? 8)));

        $libSigClient = trim((string) ($config['libelle_signature_client'] ?? ''));
        if ($libSigClient === '') {
            $libSigClient = $meta['default_sig_client'];
        }
        $libSigMiddle = trim((string) ($config['libelle_signature_receptionneur'] ?? ''));
        if ($libSigMiddle === '') {
            $libSigMiddle = $meta['default_sig_middle'] ?? 'LE RÉCEPTIONNEUR';
        }
        $libSigBoutique = trim((string) ($config['libelle_signature_boutique'] ?? ''));
        if ($libSigBoutique === '') {
            $libSigBoutique = $meta['default_sig_boutique'];
        }

        return [
            'modele' => $modele,
            'model_name' => $meta['name'],
            'model_badge' => $meta['badge'],
            'primary' => $primary,
            'secondary' => $secondary,
            'default_primary' => $meta['primary'],
            'default_secondary' => $meta['secondary'],
            'palette_par_modele' => $palettes,
            'accent_bg' => $accentBg,
            'font_family' => $meta['font_family'],
            'utiliser_couleurs_modele' => $utiliserCouleursModele,
            'nom' => $nom,
            'logo' => $boutique?->logo ?? null,
            'sigle' => $sigle,
            'slogan' => $slogan,
            'adresse' => $adresse,
            'complement_adresse' => $complementAdresse,
            'telephone' => $tel1,
            'telephone_secondaire' => $tel2,
            'telephones_display' => $telephonesDisplay,
            'ville_pays' => $villePays,
            'ville' => $ville,
            'email' => $email,
            'nif' => $nif,
            'rccm' => $rccm,
            'compte_bancaire' => $compteBancaire,
            'fiscal_line' => $fiscalLine,
            'devise' => $devise,
            'format' => $format === '80MM' ? '80mm' : $format,
            'conditions_vente' => $conditionsVente,
            'footer_facture' => $footerFacture,
            'taille_police_entete' => $taillePoliceEntete,
            'entete_en_gras' => $enteteEnGras,
            'taille_police_client' => $taillePoliceClient,
            'client_en_gras' => $clientEnGras,
            'taille_police_tableau' => $taillePoliceTableau,
            'taille_police_generale' => $taillePoliceGenerale,
            'designation_en_gras' => $designationEnGras,
            'tableau_en_gras' => $tableauEnGras,
            'taille_police_totaux' => $taillePoliceTotaux,
            'totaux_en_gras' => $totauxEnGras,
            'taille_police_signatures' => $taillePoliceSignatures,
            'signatures_en_gras' => $signaturesEnGras,
            'afficher_montant_lettres' => $afficherMontantLettres,
            'afficher_lignes_vides' => $afficherLignesVides,
            'nb_lignes_carnet' => $nbLignesCarnet,
            'libelle_signature_client' => $libSigClient,
            'libelle_signature_receptionneur' => $libSigMiddle,
            'libelle_signature_boutique' => $libSigBoutique,
            'stamp_color' => $modele === 'carnet_uemoa' ? $secondary : $primary,
        ];
    }

    /**
     * Détermine les coordonnées client visibles sur les factures, pro-formas et bordereaux.
     * Si `afficher_infos_documents === false` sur le client, aucune coordonnée personnelle n'est exposée.
     *
     * @return array{visible: bool, nom: string, telephone: string, adresse: string, nif: string, rccm: string}
     */
    public static function resolvePartyVisibility($client): array
    {
        if (!$client) {
            return [
                'visible' => true,
                'nom' => 'CLIENT DE PASSAGE',
                'telephone' => '',
                'adresse' => '',
                'nif' => '',
                'rccm' => '',
            ];
        }

        $afficher = true;
        if (is_object($client) && property_exists($client, 'afficher_infos_documents') && $client->afficher_infos_documents === false) {
            $afficher = false;
        } elseif (is_object($client) && method_exists($client, 'getAttribute')) {
            $val = $client->getAttribute('afficher_infos_documents');
            if ($val === false || $val === 0 || $val === '0') {
                $afficher = false;
            }
        } elseif (is_array($client) && array_key_exists('afficher_infos_documents', $client) && !$client['afficher_infos_documents']) {
            $afficher = false;
        }

        if (!$afficher) {
            return [
                'visible' => false,
                'nom' => '',
                'telephone' => '',
                'adresse' => '',
                'nif' => '',
                'rccm' => '',
            ];
        }

        $nomRaw = trim((string) (is_array($client) ? ($client['nom'] ?? '') : ($client->nom ?? '')));
        return [
            'visible' => true,
            'nom' => ($nomRaw !== '' && strtoupper($nomRaw) !== 'ANONYME') ? $nomRaw : 'CLIENT DE PASSAGE',
            'telephone' => trim((string) (is_array($client) ? ($client['telephone'] ?? '') : ($client->telephone ?? ''))),
            'adresse' => trim((string) (is_array($client) ? ($client['adresse'] ?? '') : ($client->adresse ?? ''))),
            'nif' => trim((string) (is_array($client) ? ($client['nif'] ?? '') : ($client->nif ?? ''))),
            'rccm' => trim((string) (is_array($client) ? ($client['rccm'] ?? '') : ($client->rccm ?? ''))),
        ];
    }

    /**
     * Convertit un montant numérique en toutes lettres en français (ex: "Quatre cent cinquante mille francs CFA").
     */
    public static function montantEnLettres(float|int $amount, string $devise = 'FCFA'): string
    {
        $n = (int) round(abs((float) $amount));
        $currencyLabel = match (strtoupper(trim($devise))) {
            'FCFA', 'XOF', 'XAF', 'F', 'F CFA' => 'francs CFA',
            'EUR', '€' => 'euros',
            'USD', '$' => 'dollars',
            default => mb_strtolower(trim($devise) ?: 'francs CFA', 'UTF-8'),
        };

        if ($n === 0) {
            return 'Zéro ' . $currencyLabel;
        }

        $words = self::numberToFrenchWords($n);
        $prefix = $amount < 0 ? 'Moins ' : '';
        $text = $prefix . mb_strtoupper(mb_substr($words, 0, 1, 'UTF-8'), 'UTF-8') . mb_substr($words, 1, null, 'UTF-8');

        return $text . ' ' . $currencyLabel;
    }

    private static function numberToFrenchWords(int $number): string
    {
        if ($number === 0) {
            return 'zéro';
        }

        $parts = [];

        $milliards = intdiv($number, 1000000000);
        if ($milliards > 0) {
            $parts[] = self::numberToFrenchWords($milliards) . ' ' . ($milliards > 1 ? 'milliards' : 'milliard');
            $number %= 1000000000;
        }

        $millions = intdiv($number, 1000000);
        if ($millions > 0) {
            $parts[] = self::numberToFrenchWords($millions) . ' ' . ($millions > 1 ? 'millions' : 'million');
            $number %= 1000000;
        }

        $milliers = intdiv($number, 1000);
        if ($milliers > 0) {
            if ($milliers === 1) {
                $parts[] = 'mille';
            } else {
                $parts[] = self::convertHundreds($milliers, false) . ' mille';
            }
            $number %= 1000;
        }

        if ($number > 0) {
            $parts[] = self::convertHundreds($number, true);
        }

        return implode(' ', $parts);
    }

    private static function convertHundreds(int $n, bool $allowPluralEnd): string
    {
        $units = [
            0 => '', 1 => 'un', 2 => 'deux', 3 => 'trois', 4 => 'quatre',
            5 => 'cinq', 6 => 'six', 7 => 'sept', 8 => 'huit', 9 => 'neuf',
            10 => 'dix', 11 => 'onze', 12 => 'douze', 13 => 'treize', 14 => 'quatorze',
            15 => 'quinze', 16 => 'seize', 17 => 'dix-sept', 18 => 'dix-huit', 19 => 'dix-neuf',
        ];
        $tens = [
            2 => 'vingt', 3 => 'trente', 4 => 'quarante', 5 => 'cinquante',
            6 => 'soixante', 7 => 'soixante', 8 => 'quatre-vingt', 9 => 'quatre-vingt',
        ];

        $out = [];
        $hundreds = intdiv($n, 100);
        $rem = $n % 100;

        if ($hundreds > 0) {
            if ($hundreds === 1) {
                $out[] = 'cent';
            } else {
                $out[] = $units[$hundreds] . ' cent' . ($rem === 0 && $allowPluralEnd ? 's' : '');
            }
        }

        if ($rem > 0) {
            if ($rem < 20) {
                $out[] = $units[$rem];
            } else {
                $ten = intdiv($rem, 10);
                $unit = $rem % 10;

                if ($ten === 7) {
                    $out[] = $unit === 1 ? 'soixante et onze' : 'soixante-' . $units[10 + $unit];
                } elseif ($ten === 9) {
                    $out[] = 'quatre-vingt-' . $units[10 + $unit];
                } elseif ($ten === 8) {
                    $out[] = $unit === 0
                        ? 'quatre-vingt' . ($allowPluralEnd ? 's' : '')
                        : 'quatre-vingt-' . $units[$unit];
                } else {
                    if ($unit === 0) {
                        $out[] = $tens[$ten];
                    } elseif ($unit === 1) {
                        $out[] = $tens[$ten] . ' et un';
                    } else {
                        $out[] = $tens[$ten] . '-' . $units[$unit];
                    }
                }
            }
        }

        return implode(' ', $out);
    }
}
