<div align="center">
🚀 SEO & GEO Studio IA — Suite d'Audit Multi-Agents (V2.3)
Plateforme complète d'audit SEO Technique, Sitemap & Silos, GEO/AEO (AI Search), Schema.org JSON-LD, E-E-A-T et SEO Local — 100 % gratuite et prête pour la génération de prospects.
Version IA Engine Backend Propulsé par
Présentation • Architecture • Les 7 Modules • Lead-Gen E-mail • Installation • Quotas & Sécurité
</div>

📋 Table des matières
Présentation
Architecture Technique
Pipeline Anti-Blocage & Extraction Multi-Niveaux
Les 7 Modules d'Audit Intégrés
Système de Rapports par E-mail (Lead-Gen)
Installation & Déploiement
Référence des Endpoints proxy.php
Quotas Gratuits & Sécurité
Dépannage & FAQ Technique
Crédits

🎯 Présentation
SEO & GEO Studio IA est une application web autonome conçue pour transformer n'importe quelle URL (ou code source HTML) en un diagnostic SEO & IA complet en moins de 30 secondes.
Contrairement aux auditeurs classiques limités aux balises HTML de la page d'accueil, cette suite combine :
L'analyse réelle du DOM et des métadonnées (<title>, <meta>, canonical, OpenGraph, arborescence H1 → H6, attributs alt, maillage interne/externe).
Les données officielles Google Lighthouse via l'API publique gratuite PageSpeed Insights (Scores Performance/SEO + Core Web Vitals LCP, CLS, FCP, TBT).
L'exploration de l'architecture globale du site via /sitemap.xml avec classification automatique par silos sémantiques (Services, Villes/Local, Blog, Core) et échantillonnage multi-pages.
L'optimisation pour les moteurs IA (GEO / AEO) : audit des permissions crawlers (GPTBot, OAI-SearchBot, ClaudeBot, PerplexityBot, Google-Extended), détection et génération en 1 clic de /llms.txt et /robots.txt.
Un tunnel d'acquisition client intégré : les rapports .MD et .PDF personnalisables sont expédiés exclusivement par e-mail au visiteur, avec copie cachée (CCI / Bcc) systématique vers contact@sowaz.fr.

🏗 Architecture Technique
L'application repose sur une architecture ultra-légère à 2 fichiers, sans base de données, sans Node.js et sans dépendance Composer :
audit.sowaz.fr/
├── index.html      # Interface SPA complète (Tailwind CSS, Vanilla JS, jsPDF, Mode Sombre/Clair)
└── proxy.php       # Relais serveur sécurisé (cURL, API Gemini/Groq, SMTP SSL/TLS & Anti-Abus)
Diagramme de flux global
flowchart TB
    User["👤 Visiteur / Prospect\n(Navigateur Web)"]
    UI["🖥️ index.html\n(Interface SPA & Parseur DOM)"]
    Proxy["🛡️ proxy.php\n(Relais Serveur PHP 8+)"]
    
    Target["🌐 Site Web Audité\n(HTML, robots.txt, llms.txt, sitemap.xml)"]
    PSI["⚡ Google PageSpeed API\n(Lighthouse Mobile & CWV)"]
    AI["🧠 Google AI Studio / Groq\n(gemini-3.5-flash-lite / llama-3.3-70b)"]
    SMTP["📧 Serveur SMTP / Mail\n(Envoi .MD ou .PDF)"]
    InboxUser["📥 Boîte Mail Prospect"]
    InboxSowaz["📥 contact@sowaz.fr\n(Copie Cachée CCI)"]

    User -->|"1. Saisit URL + Mot-clé"| UI
    UI <-->|"2. Crawl HTML & Sitemap"| Proxy
    Proxy <-->|"cURL + Protection SSRF"| Target
    UI <-->|"3. Core Web Vitals"| PSI
    UI <-->|"4. Prompt structuré JSON"| Proxy
    Proxy <-->|"Clé API masquée"| AI
    User -->|"5. Demande rapport + E-mail"| UI
    UI -->|"6. Base64 .PDF / .MD"| Proxy
    Proxy -->|"7. MIME Multipart"| SMTP
    SMTP --> InboxUser
    SMTP -.->|"CCI Automatique"| InboxSowaz

🛡️ Pipeline Anti-Blocage & Extraction Multi-Niveaux
Pour éviter tout faux positif lorsqu'un site cible utilise un pare-feu WAF (Cloudflare, Tiger Protect, Wordfence) ou applique un rate-limiting (HTTP 403 / HTTP 429), le moteur d'extraction exécute une cascade intelligente :
flowchart LR
    A["URL Cible"] --> B{"1. proxy.php\n(cURL serveur)"}
    B -->|200 OK| DOM["✅ Parseur DOM\n100 % Complet"]
    B -->|Indisponible| C{"2. Lecture Directe\nCORS Navigateur"}
    C -->|200 OK| DOM
    C -->|Bloqué CORS| D{"3. Relais AllOrigins\n& CodeTabs"}
    D -->|200 OK| DOM
    D -->|403 / 429| E{"4. Jina Reader\n(Rendu JS Markdown)"}
    E -->|200 OK| DOM
    E -->|403 / 429| F["5. Repli Google Search\n+ Lighthouse PSI"]
    F --> Banner["⚠️ Bandeau Diagnostic\n+ Mode Coller HTML (Ctrl+U)"]
[!TIP] Mode « Coller le code HTML / Texte » : Pour tout site protégé par un captcha strict, l'utilisateur peut copier le code source de la page (Ctrl + U puis Ctrl + A, Ctrl + C) et le coller directement dans l'onglet dédié pour une analyse 100 % exacte sans requête réseau externe.

🧩 Les 7 Modules d'Audit Intégrés
L'interface affiche les 7 modules sur une grille de navigation directe à 2 lignes (sans défilement horizontal) :
Onglet	Module	Fonctionnalités & Livrables
1	Audit Global & Plan	Score de santé /100, jauge visuelle, 6 sous-scores par pilier, synthèse exécutive IA et plan d'action filtrable (CRITIQUE, HAUTE, MOYENNE) avec correctifs de code prêts à copier.
2	SEO Technique & Silos	Simulateur SERP Google en direct, métriques Core Web Vitals (LCP, CLS, FCP, TBT), checklist technique, arborescence H1 → H6, audit des balises alt et cartographie Sitemap XML (Silos Services, Villes, Blog, Core + échantillonnage multi-pages).
3	GEO & AEO (IA Search)	Score de citabilité IA, vérification en direct de /robots.txt, /llms.txt et /sitemap.xml, matrice des crawlers IA (GPTBot, OAI-SearchBot, ClaudeBot, PerplexityBot, Google-Extended) et générateur /llms.txt & robots.txt.
4	Schema.org JSON-LD	Inspecteur des balisages application/ld+json présents et générateur JSON-LD IA conforme aux Google Rich Results (LocalBusiness, Organization, Service, FAQPage, Article, Product, BreadcrumbList).
5	Contenu, E-E-A-T & Cocon	Évaluation des 4 piliers Google (Expérience, Expertise, Autorité, Fiabilité) et générateur de cocon sémantique (Page Pilier + 6 Satellites + ancres internes + questions PAA).
6	SEO Local & GBP	Extraction automatique des coordonnées NAP (numéros de téléphone, e-mails, codes postaux/communes) et feuille de route Google Business Profile & maillage local.
7	Comparateur Concurrent	Analyse comparative face-à-face entre votre page et une URL concurrente (Title, volume de mots, structure Hn, liens internes, schémas JSON-LD, avantages et opportunités).

📩 Système de Rapports par E-mail (Lead-Gen)
Afin de transformer l'outil en aimant à prospects (lead magnet), le téléchargement direct des rapports complets est désactivé au profit d'un envoi par e-mail :
┌─────────────────────────────────────────────────────────────────────┐
│  📩 Recevoir le Rapport d'Audit par E-mail                          │
├─────────────────────────────────────────────────────────────────────┤
│  Adresse e-mail de réception * : [ prospect@entreprise.fr        ]  │
│                                                                     │
│  Sections à inclure :                                               │
│  [✓] 1. Audit Global, Sous-Scores & Plan d'Action Priorisé          │
│  [✓] 2. SEO Technique, Core Web Vitals & Silos Services/Villes      │
│  [✓] 3. GEO & AEO (IA Search, Crawlers IA, robots.txt & llms.txt)   │
│  [✓] 4. Données Structurées Schema.org JSON-LD                      │
│  [✓] 5. Contenu, Critères E-E-A-T & Cocon Sémantique                │
│  [✓] 6. SEO Local, Cohérence NAP & Google Business Profile          │
│  [✓] 7. Comparateur Concurrent                                      │
│                                                                     │
│              [ ✉️ Recevoir le .MD ]   [ 📄 Recevoir le .PDF ]        │
└─────────────────────────────────────────────────────────────────────┘
Sélection modulaire : Le visiteur choisit exactement quelles sections parmi les 7 audits il souhaite inclure.
Génération client : Le fichier .md (Markdown structuré) ou .pdf (document multi-pages mis en page avec en-tête et pied de page sowaz.fr via jsPDF) est généré en mémoire.
Expédition serveur & CCI : proxy.php?action=send_report expédie le message avec la pièce jointe au prospect et ajoute automatiquement contact@sowaz.fr en copie cachée (CCI / Bcc).

⚙️ Installation & Déploiement
Prérequis serveur
Hébergement web avec PHP 8.0 ou supérieur.
Extensions PHP actives : curl, json, openssl (actives par défaut sur cPanel, o2switch, OVH, Plesk).
Certificat SSL / HTTPS actif sur le sous-domaine (ex. https://audit.sowaz.fr).
Étape 1 : Obtenir une clé API IA gratuite (sans carte bancaire)
Fournisseur	Modèle par défaut	Lien d'inscription	Quotas gratuits
Google AI Studio (Recommandé)	gemini-3.5-flash-lite	aistudio.google.com/apikey	15 req/min • 500 req/jour
Groq Cloud (Alternative rapide)	llama-3.3-70b-versatile	console.groq.com/keys	Tier gratuit généreux
Étape 2 : Configurer proxy.php
Ouvrez proxy.php et renseignez votre clé API gratuite ainsi que vos paramètres d'envoi d'e-mails (lignes 18 à 40) :
// 1. Clé API gratuite
$ACTIVE_PROVIDER = 'gemini';
$GEMINI_API_KEY  = 'AIzaSyVotreCleGratuiteGoogleAIStudio';
$GEMINI_MODEL    = 'gemini-3.5-flash-lite';

// 2. E-mails & Copie Cachée (CCI)
$REPORT_FROM_EMAIL = 'contact@sowaz.fr';
$REPORT_FROM_NAME  = 'SEO & GEO Studio IA - sowaz.fr';
$REPORT_BCC_EMAIL  = 'contact@sowaz.fr';

// 3. SMTP Authentifié (Fortement recommandé sur OVH / o2switch / cPanel)
$SMTP_HOST   = 'mail.sowaz.fr';      // ou 'ssl0.ovh.net'
$SMTP_PORT   = 465;                  // 465 (SSL) ou 587 (STARTTLS)
$SMTP_SECURE = 'ssl';                // 'ssl' ou 'tls'
$SMTP_USER   = 'contact@sowaz.fr';
$SMTP_PASS   = 'VOTRE_MOT_DE_PASSE_MAIL';
[!IMPORTANT] Pourquoi renseigner $SMTP_HOST ? Sur de nombreux hébergements mutualisés, la fonction native mail() de PHP réécrit les en-têtes Content-Type: multipart/mixed, ce qui affiche la pièce jointe en Base64 brut. L'utilisation du client SMTP authentifié intégré dans proxy.php garantit une délivrabilité parfaite et des pièces jointes .PDF / .MD 100 % conformes.
Étape 3 : Mise en ligne
Téléversez index.html et proxy.php dans le dossier racine de audit.sowaz.fr.
Testez l'envoi d'e-mail avec pièce jointe en ouvrant dans votre navigateur : https://audit.sowaz.fr/proxy.php?action=test_mail&to=contact@sowaz.fr
Ouvrez https://audit.sowaz.fr : le badge en haut à droite affiche automatiquement Serveur sowaz.fr (gemini-3.5-flash-lite).

🔌 Référence des Endpoints proxy.php
Endpoint	Méthode	Rôle
proxy.php?action=ping	GET	Vérifie la disponibilité du relais, la présence de la clé API et le mode mail actif (smtp ou php_mail).
proxy.php?action=fetch&url=...	GET	Télécharge le contenu HTML, XML ou TXT d'une URL externe via cURL (max 2 Mo).
proxy.php?action=ai	POST	Transmet le prompt système et utilisateur à Gemini ou Groq sans exposer la clé API au client.
proxy.php?action=send_report	POST	Expédie le rapport .md ou .pdf en pièce jointe MIME au prospect avec copie CCI à contact@sowaz.fr.
proxy.php?action=test_mail&to=...	GET	Route de diagnostic permettant de tester immédiatement l'envoi d'un e-mail avec pièce jointe.

📊 Quotas Gratuits & Sécurité
Capacité d'analyse sur le Tier Gratuit Google AI Studio (gemini-3.5-flash-lite)
Le crawl HTML, Google PageSpeed Insights et l'exploration du sitemap.xml sont illimités et gratuits. Seule la synthèse IA consomme 1 requête :
Plafond Google gratuit : 15 requêtes / minute • 250 000 tokens / minute • 500 requêtes / jour (remise à zéro chaque jour à 9h00 heure de Paris).
Capacité réelle :
Jusqu'à 500 audits complets par jour (en utilisation standard).
Environ 250 audits complets + générateurs bonus (Schema.org, Cocon sémantique, Comparateur concurrent).
Protections de sécurité intégrées
Anti-SSRF (FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) : Bloque toute tentative de crawl vers 127.0.0.1, localhost ou les adresses IP du réseau interne de l'hébergeur.
Restriction CORS stricte : Seul le domaine hébergeant l'application (audit.sowaz.fr) est autorisé à interroger proxy.php.
Anti-Abus par IP : Limitation intégrée à 45 requêtes / heure / IP ($MAX_REQUESTS_PER_HOUR) pour protéger votre quota API quotidien.
Protection contre l'injection d'en-têtes SMTP : Nettoyage strict des retours à la ligne (\r\n) sur les adresses e-mail et noms de fichiers.

🔧 Dépannage & FAQ Technique
<details> <summary><strong>1. Le rapport reçu par e-mail affiche du code Base64 brut au lieu de la pièce jointe</strong></summary>
Cela signifie que la fonction mail() de votre hébergeur réécrit l'en-tête Content-Type: multipart/mixed. Renseignez simplement les 5 variables $SMTP_HOST, $SMTP_PORT, $SMTP_SECURE, $SMTP_USER et $SMTP_PASS en haut de proxy.php pour activer l'envoi SMTP authentifié. </details>
<details> <summary><strong>2. L'analyse d'un site affiche une limitation HTTP 403 ou 429</strong></summary>
Certains sites bloquent les requêtes automatisées provenant de datacenters ou limitent la cadence de crawl (ex. erreurs 429 Too Many Requests sur les pare-feux mutualisés). Utilisez le bouton « Coller le code HTML (Ctrl+U) » pour auditer la page sans aucune restriction. </details>
<details> <summary><strong>3. Le bouton d'envoi d'e-mail indique « Version proxy.php obsolète »</strong></summary>
Videz le cache de votre navigateur (Ctrl + F5) et assurez-vous d'avoir bien remplacé l'ancien proxy.php sur votre serveur par la version V2.3. </details>

🤝 Crédits
Conçu, développé et propulsé par Alain Doyen pour sowaz.fr — Agence Web, Référencement SEO, GEO & Solutions IA à Nantes.
