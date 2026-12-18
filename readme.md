# 🚀 SEO & GEO Studio IA — Suite d'Audit Multi-Agents (V2.6)

**Plateforme complète d'audit SEO Technique, Sitemap & Silos, GEO/AEO (AI Search), Schema.org JSON-LD, E-E-A-T et SEO Local — multilingue (FR / EN / ES), 100 % gratuite, haute disponibilité (Failover Gemini ↔ Groq) et prête pour la génération de prospects.**

[Présentation](#-présentation) • [Nouveautés V2.6](#-historique-des-versions-changelog) • [Architecture](#-architecture-technique) • [Les 7 Modules](#-les-7-modules-daudit-intégrés) • [Lead-Gen E-mail](#-système-de-rapports-par-e-mail-lead-gen) • [Installation](#-installation--déploiement)

---

## 📋 Table des matières

1. [Présentation](#-présentation)
2. [Historique des Versions (Changelog)](#-historique-des-versions-changelog)
3. [Architecture Technique & Failover Multi-API](#-architecture-technique--failover-multi-api)
4. [Pipeline Anti-Blocage & Extraction Multi-Niveaux](#-pipeline-anti-blocage--extraction-multi-niveaux)
5. [Les 7 Modules d'Audit Intégrés](#-les-7-modules-daudit-intégrés)
6. [Système de Rapports par E-mail (Lead-Gen)](#-système-de-rapports-par-e-mail-lead-gen)
7. [Installation & Déploiement](#-installation--déploiement)
8. [Référence des Endpoints `proxy.php`](#-référence-des-endpoints-proxyphp)
9. [Quotas Gratuits & Sécurité](#-quotas-gratuits--sécurité)
10. [Dépannage & FAQ Technique](#-dépannage--faq-technique)
11. [Crédits](#-crédits)

---

## 🎯 Présentation

**SEO & GEO Studio IA** est une application web autonome conçue pour transformer n'importe quelle URL (ou code source HTML) en un **diagnostic SEO & IA complet** en moins de 30 secondes.

Contrairement aux auditeurs classiques limités aux balises HTML de la page d'accueil, cette suite combine :

* **L'analyse réelle du DOM et des métadonnées** (`<title>`, `<meta>`, `canonical`, `OpenGraph`, arborescence `H1 → H6`, attributs `alt`, maillage interne/externe).
* **Les données officielles Google Lighthouse** via l'API publique gratuite **PageSpeed Insights** (Scores Performance/SEO + Core Web Vitals `LCP`, `CLS`, `FCP`, `TBT`).
* **L'exploration de l'architecture globale du site** via `/sitemap.xml` avec classification automatique par **silos sémantiques** (*Services*, *Villes/Local*, *Blog*, *Core*) et échantillonnage multi-pages.
* **L'optimisation pour les moteurs IA (GEO / AEO)** : audit des permissions crawlers (`GPTBot`, `OAI-SearchBot`, `ClaudeBot`, `PerplexityBot`, `Google-Extended`), détection et génération en 1 clic de `/llms.txt` et `/robots.txt`.
* **Une haute disponibilité gratuite (Failover V2.5.1)** : bascule automatique entre **Google Gemini (`gemini-3.5-flash-lite` / `gemini-2.5-flash`, clés `AIza*` et Vertex Express `AQ.*`)** et **Groq Cloud (`openai/gpt-oss-120b` / `openai/gpt-oss-20b` + auto-découverte `/v1/models`)** dès qu'un plafond ou une erreur API survient.
* **Un tunnel d'acquisition client intégré** : les rapports `.MD` et `.PDF` personnalisables sont expédiés exclusivement par e-mail au visiteur, avec copie cachée (**CCI / Bcc**) systématique vers `contact@sowaz.fr`.

---

## 🆕 Historique des Versions (Changelog)

### **V2.6 (Actuelle) — Interface Multilingue (FR par défaut / EN / ES) & Rapports Localisés**
* **Sélecteur de langue intégré dans le header (`FR` | `EN` | `ES`) :** Interface par défaut en français avec bascule instantanée vers l'anglais ou l'espagnol (sauvegardée dans `localStorage`).
* **Prompts IA, générateurs & rapports multilingues :** L'audit IA, les générateurs (`Schema.org`, `/llms.txt`, `Cocon sémantique`, `Comparateur`), les exports `.MD` / `.PDF` et l'e-mail envoyé via `proxy.php?action=send_report` s'adaptent automatiquement à la langue choisie.

### **V2.5.1 — Migration Groq (`openai/gpt-oss-120b`) & Diagnostic Multi-Endpoints**
* **Remplacement des modèles Groq retirés (août 2026) :** Migration de `llama-3.3-70b-versatile` / `llama-3.1-8b-instant` vers **`openai/gpt-oss-120b`** et **`openai/gpt-oss-20b`**, avec auto-découverte automatique via `GET /openai/v1/models` en cas d'erreur `404`.
* **Diagnostic complet `?action=test_ai` :** Affiche l'ensemble des tentatives (endpoints Vertex Express / AI Studio et modèles) pour identifier immédiatement une clé expirée ou révoquée.

### **V2.5 — Fiabilisation IA Gemini (`AIza*` / `AQ.*`) & Groq + Diagnostic `?action=test_ai`**
* **Routage intelligent Gemini :** Prise en charge native des nouvelles clés Google au format `AQ.` (Vertex AI Express `aiplatform.googleapis.com`) et des clés `AIza*` (`generativelanguage.googleapis.com`) avec bascule automatique entre les deux endpoints, suppression du `Referer` bloquant et extraction multi-parts (compatible modèles *thinking*).
* **Tolérance aux pannes Groq :** Repli automatique sans `response_format: json_object` en cas d'erreur HTTP `400`, et bascule vers `llama-3.1-8b-instant` si le modèle principal est saturé.
* **Diagnostic IA intégré :** Ajout de l'endpoint `proxy.php?action=test_ai` et du bouton **« Tester Gemini & Groq »** dans la fenêtre de réglages pour vérifier chaque clé en direct.

### **V2.4 — Bascule Automatique Multi-API (Failover Gemini ↔ Groq)**
* **Failover IA intelligent dans `proxy.php` :** Si vous renseignez à la fois votre clé gratuite Google AI Studio et votre clé gratuite Groq, le relais serveur bascule automatiquement et de façon transparente vers le fournisseur de secours dès qu'une erreur de quota (`HTTP 429`), une surcharge (`HTTP 503`) ou un timeout survient sur le fournisseur principal.
* **Indicateur de haute disponibilité dans `index.html` :** Le badge serveur et la fenêtre de configuration affichent l'état du failover actif (`Failover Gemini ↔ Groq actif`) et notifient l'utilisateur lorsqu'une bascule s'opère en direct.
* **Diagnostic `?action=ping` enrichi :** Remonte l'état des clés primaire et secondaire ainsi que l'activation du mode haute disponibilité.

### **V2.3 — Client SMTP Authentifié Natif & Migration Gemini 3.5**
* Migration du modèle par défaut vers **`gemini-3.5-flash-lite`**.
* Intégration d'un client **SMTP SSL/TLS natif** (ports `465` et `587`) dans `proxy.php` sans dépendance externe pour contourner la réécriture des en-têtes `mail()` sur les hébergements mutualisés.
* Ajout de l'endpoint de diagnostic `?action=test_mail` et affichage des retours d'envoi directement dans la fenêtre modale d'export.

### **V2.2 — Tunnel Lead-Gen & Rapports par E-mail avec Copie CCI**
* Suppression du téléchargement direct des fichiers `.MD` et `.PDF` au profit d'un **envoi obligatoire par e-mail**.
* Ajout de la sélection modulaire des 7 analyses avant expédition et envoi systématique d'une copie cachée (**CCI / Bcc**) à `contact@sowaz.fr`.

### **V2.0 — Architecture Client/Serveur Autonome (`audit.sowaz.fr`)**
* Création de `proxy.php` pour masquer les clés API côté serveur, contourner les blocages CORS via `cURL` et protéger l'instance contre les requêtes SSRF et abus IP.

### **V1.0 — Lancement Initial & Cartographie Sitemap / Silos**
* Interface SPA complète à 7 modules sur 2 lignes, parseur DOM, intégration Google PageSpeed Insights, générateurs `llms.txt` / `robots.txt` / `Schema.org` / `Cocon Sémantique` et crédit `sowaz.fr`.

---

## 🏗 Architecture Technique & Failover Multi-API

L'application repose sur une architecture **ultra-légère à 2 fichiers**, sans base de données, sans Node.js et sans dépendance Composer :

```text
audit.sowaz.fr/
├── index.html      # Interface SPA complète (Tailwind CSS, Vanilla JS, jsPDF, Mode Sombre/Clair)
└── proxy.php       # Relais serveur sécurisé (cURL, Failover Gemini ↔ Groq, SMTP SSL/TLS & Anti-Abus)
```

### Diagramme de flux global & Failover V2.5

```mermaid
flowchart TB
    User["👤 Visiteur / Prospect\n(Navigateur Web)"]
    UI["🖥️ index.html\n(Interface SPA & Parseur DOM)"]
    Proxy["🛡️ proxy.php (V2.5)\n(Relais Serveur PHP 8+)"]
    
    Target["🌐 Site Web Audité\n(HTML, robots.txt, llms.txt, sitemap.xml)"]
    PSI["⚡ Google PageSpeed API\n(Lighthouse Mobile & CWV)"]
    AI1["🧠 Fournisseur Principal\nGoogle AI Studio (gemini-3.5-flash-lite)"]
    AI2["⚡ Fournisseur Secours (Failover)\nGroq Cloud (openai/gpt-oss-120b)"]
    SMTP["📧 Serveur SMTP / Mail\n(Envoi .MD ou .PDF)"]
    InboxUser["📥 Boîte Mail Prospect"]
    InboxSowaz["📥 votre email\n(Copie Cachée CCI)"]

    User -->|"1. Saisit URL + Mot-clé"| UI
    UI <-->|"2. Crawl HTML & Sitemap"| Proxy
    Proxy <-->|"cURL + Protection SSRF"| Target
    UI <-->|"3. Core Web Vitals"| PSI
    UI -->|"4. Prompt structuré JSON"| Proxy
    Proxy -->|"5a. Appel principal"| AI1
    AI1 -.->|"HTTP 429 (Quota atteint)"| Proxy
    Proxy -.->|"5b. Bascule auto (Failover)"| AI2
    User -->|"6. Demande rapport + E-mail"| UI
    UI -->|"7. Base64 .PDF / .MD"| Proxy
    Proxy -->|"8. MIME Multipart"| SMTP
    SMTP --> InboxUser
    SMTP -.->|"CCI Automatique"| InboxSowaz
```

---

## 🛡️ Pipeline Anti-Blocage & Extraction Multi-Niveaux

Pour éviter tout faux positif lorsqu'un site cible utilise un pare-feu WAF (Cloudflare, Tiger Protect, Wordfence) ou applique un *rate-limiting* (`HTTP 403` / `HTTP 429`), le moteur d'extraction exécute une cascade intelligente :

```mermaid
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
```

> [!TIP]
> **Mode « Coller le code HTML / Texte » :** Pour tout site protégé par un captcha strict, l'utilisateur peut copier le code source de la page (`Ctrl + U` puis `Ctrl + A`, `Ctrl + C`) et le coller directement dans l'onglet dédié pour une analyse 100 % exacte sans requête réseau externe.

---

## 🧩 Les 7 Modules d'Audit Intégrés

L'interface affiche les 7 modules sur une grille de navigation directe à **2 lignes (sans défilement horizontal)** :

| Onglet | Module | Fonctionnalités & Livrables |
| :---: | :--- | :--- |
| **1** | **Audit Global & Plan** | Score de santé `/100`, jauge visuelle, 6 sous-scores par pilier, synthèse exécutive IA et **plan d'action filtrable** (`CRITIQUE`, `HAUTE`, `MOYENNE`) avec correctifs de code prêts à copier. |
| **2** | **SEO Technique & Silos** | **Simulateur SERP Google** en direct, métriques **Core Web Vitals** (`LCP`, `CLS`, `FCP`, `TBT`), checklist technique, arborescence `H1 → H6`, audit des balises `alt` et **cartographie Sitemap XML** (Silos *Services*, *Villes*, *Blog*, *Core* + échantillonnage multi-pages). |
| **3** | **GEO & AEO (IA Search)** | Score de citabilité IA, vérification en direct de `/robots.txt`, `/llms.txt` et `/sitemap.xml`, matrice des crawlers IA (`GPTBot`, `OAI-SearchBot`, `ClaudeBot`, `PerplexityBot`, `Google-Extended`) et **générateur `/llms.txt` & `robots.txt`**. |
| **4** | **Schema.org JSON-LD** | Inspecteur des balisages `application/ld+json` présents et **générateur JSON-LD IA** conforme aux Google Rich Results (`LocalBusiness`, `Organization`, `Service`, `FAQPage`, `Article`, `Product`, `BreadcrumbList`). |
| **5** | **Contenu, E-E-A-T & Cocon** | Évaluation des 4 piliers Google (*Expérience*, *Expertise*, *Autorité*, *Fiabilité*) et **générateur de cocon sémantique** (Page Pilier + 6 Satellites + ancres internes + questions PAA). |
| **6** | **SEO Local & GBP** | Extraction automatique des coordonnées **NAP** (numéros de téléphone, e-mails, codes postaux/communes) et feuille de route Google Business Profile & maillage local. |
| **7** | **Comparateur Concurrent** | Analyse comparative face-à-face entre votre page et une URL concurrente (Title, volume de mots, structure Hn, liens internes, schémas JSON-LD, avantages et opportunités). |

---

## 📩 Système de Rapports par E-mail (Lead-Gen)

Afin de transformer l'outil en **aimant à prospects (*lead magnet*)**, le téléchargement direct des rapports complets est désactivé au profit d'un envoi par e-mail :

```text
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
```

1. **Sélection modulaire :** Le visiteur choisit exactement quelles sections parmi les 7 audits il souhaite inclure.
2. **Génération client :** Le fichier `.md` (Markdown structuré) ou `.pdf` (document multi-pages mis en page avec en-tête et pied de page `sowaz.fr` via `jsPDF`) est généré en mémoire.
3. **Expédition serveur & CCI :** `proxy.php?action=send_report` expédie le message avec la pièce jointe au prospect et ajoute automatiquement **`contact@sowaz.fr` en copie cachée (CCI / Bcc)**.

---

## ⚙️ Installation & Déploiement

### Prérequis serveur

* Hébergement web avec **PHP 8.0 ou supérieur**.
* Extensions PHP actives : `curl`, `json`, `openssl` (actives par défaut sur cPanel, o2switch, OVH, Plesk).
* Certificat **SSL / HTTPS** actif sur le sous-domaine (ex. `https://audit.sowaz.fr`).

### Étape 1 : Obtenir vos clés API IA gratuites (sans carte bancaire)

Renseigner **les deux clés** active automatiquement la bascule de secours (**Failover V2.5**) :

| Rôle | Fournisseur | Modèle par défaut | Lien d'inscription | Quotas gratuits |
| :--- | :--- | :--- | :--- | :--- |
| **Principal** | **Google AI Studio** | `gemini-3.5-flash-lite` | [aistudio.google.com/apikey](https://aistudio.google.com/apikey) | **15 req/min • 500 req/jour** |
| **Secours (Failover)** | **Groq Cloud** | `openai/gpt-oss-120b` | [console.groq.com/keys](https://console.groq.com/keys) | Tier gratuit haute vitesse |

### Étape 2 : Configurer `proxy.php`

Ouvrez `proxy.php` et renseignez vos clés API gratuites ainsi que vos paramètres d'envoi d'e-mails (lignes 18 à 44) :

```php
// 1. Clés API gratuites & Bascule Automatique (Failover V2.5)
$PRIMARY_PROVIDER   = 'gemini'; // 'gemini' ou 'groq'
$ENABLE_AI_FAILOVER = true;     // Bascule automatiquement sur le 2e fournisseur si quota atteint

// Clé gratuite Google AI Studio (https://aistudio.google.com/apikey)
$GEMINI_API_KEY = 'AIzaSyVotreCleGratuiteGoogleAIStudio';
$GEMINI_MODEL   = 'gemini-3.5-flash-lite';

// Clé gratuite Groq Cloud (https://console.groq.com/keys)
$GROQ_API_KEY   = 'gsk_VotreCleGratuiteGroqCloud';
$GROQ_MODEL     = 'openai/gpt-oss-120b';

// 2. E-mails & Copie Cachée (CCI)
$REPORT_FROM_EMAIL = 'ajoutez votre email';
$REPORT_FROM_NAME  = 'SEO & GEO Studio IA - sowaz.fr';
$REPORT_BCC_EMAIL  = 'ajoutez votre email';

// 3. SMTP Authentifié (Fortement recommandé sur OVH / o2switch / cPanel)
$SMTP_HOST   = 'ajoutez votre smtp';      // ou 'ssl0.ovh.net'
$SMTP_PORT   = 465;                  // 465 (SSL) ou 587 (STARTTLS)
$SMTP_SECURE = 'ssl';                // 'ssl' ou 'tls'
$SMTP_USER   = 'ajoutez votre user';
$SMTP_PASS   = 'VOTRE_MOT_DE_PASSE_MAIL';
```

> [!IMPORTANT]
> **Pourquoi renseigner `$SMTP_HOST` ?** Sur de nombreux hébergements mutualisés, la fonction native `mail()` de PHP réécrit les en-têtes `Content-Type: multipart/mixed`, ce qui affiche la pièce jointe en Base64 brut. L'utilisation du client **SMTP authentifié intégré** dans `proxy.php` garantit une délivrabilité parfaite et des pièces jointes `.PDF` / `.MD` 100 % conformes.

### Étape 3 : Mise en ligne

1. Téléversez `index.html` et `proxy.php` dans le dossier racine de `audit.sowaz.fr`.
2. Testez l'envoi d'e-mail avec pièce jointe en ouvrant dans votre navigateur :
   `https://audit.sowaz.fr/proxy.php?action=test_mail&to=contact@sowaz.fr`
3. Ouvrez `https://audit.sowaz.fr` : le badge en haut à droite affiche automatiquement **`Serveur sowaz.fr (gemini-3.5-flash-lite + Failover)`**.

---

## 🔌 Référence des Endpoints `proxy.php`

| Endpoint | Méthode | Rôle |
| :--- | :---: | :--- |
| `proxy.php?action=ping` | `GET` | Vérifie la disponibilité du relais, l'état des clés primaire/secondaire, le failover et le mode mail actif (`smtp` ou `php_mail`). |
| `proxy.php?action=test_ai` | `GET` | Teste en direct les clés Gemini et Groq configurées et affiche le code HTTP, l'endpoint, la latence ou l'erreur exacte. |
| `proxy.php?action=fetch&url=...` | `GET` | Télécharge le contenu HTML, XML ou TXT d'une URL externe via `cURL` (max 2 Mo). |
| `proxy.php?action=ai` | `POST` | Transmet le prompt à Gemini ou Groq avec bascule automatique (Failover) en cas de quota atteint (`HTTP 429`). |
| `proxy.php?action=send_report` | `POST` | Expédie le rapport `.md` ou `.pdf` en pièce jointe MIME au prospect avec copie CCI à `contact@sowaz.fr`. |
| `proxy.php?action=test_mail&to=...` | `GET` | Route de diagnostic permettant de tester immédiatement l'envoi d'un e-mail avec pièce jointe. |

---

## 📊 Quotas Gratuits & Sécurité

### Capacité d'analyse sur le Tier Gratuit (Gemini + Failover Groq)

Le crawl HTML, Google PageSpeed Insights et l'exploration du `sitemap.xml` sont **illimités et gratuits**. Seule la synthèse IA consomme 1 requête :

* **Plafond Google AI Studio gratuit (`gemini-3.5-flash-lite`) :** `15 requêtes / minute` • `250 000 tokens / minute` • `500 requêtes / jour` (remise à zéro chaque jour à 9h00 heure de Paris).
* **Capacité réelle avec Failover V2.5 :**
  * **Jusqu'à 500 audits complets par jour** sur Gemini + relais transparent sur **Groq Cloud** en cas de pic de trafic (> 15 audits/minute) ou de dépassement quotidien.
  * Aucune interruption de service pour vos visiteurs.

### Protections de sécurité intégrées

* **Anti-SSRF (`FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE`) :** Bloque toute tentative de crawl vers `127.0.0.1`, `localhost` ou les adresses IP du réseau interne de l'hébergeur.
* **Restriction CORS stricte :** Seul le domaine hébergeant l'application (`audit.sowaz.fr`) est autorisé à interroger `proxy.php`.
* **Anti-Abus par IP :** Limitation intégrée à `45 requêtes / heure / IP` (`$MAX_REQUESTS_PER_HOUR`) pour protéger votre quota API quotidien.
* **Protection contre l'injection d'en-têtes SMTP :** Nettoyage strict des retours à la ligne (`\r\n`) sur les adresses e-mail et noms de fichiers.

---

## 🔧 Dépannage & FAQ Technique

**1. Pourquoi l'e-mail reçu affiche-t-il du code Base64 brut (`--SOWAZMIME...`) ?**
Cela signifie que la fonction `mail()` de votre hébergeur réécrit l'en-tête `Content-Type: multipart/mixed`. Renseignez simplement les 5 variables `$SMTP_HOST`, `$SMTP_PORT`, `$SMTP_SECURE`, `$SMTP_USER` et `$SMTP_PASS` en haut de `proxy.php` pour activer l'envoi SMTP authentifié.

**2. Pourquoi certains sites affichent-ils un bandeau d'avertissement anti-bot ?**
Certains sites bloquent les requêtes automatisées provenant de datacenters ou limitent la cadence de crawl (ex. erreurs `429 Too Many Requests` sur les pare-feux mutualisés). Utilisez le bouton **« Coller le code HTML (Ctrl+U) »** pour auditer la page sans aucune restriction.

**3. Comment vérifier que le Failover V2.5 est bien actif ?**
Ouvrez `https://audit.sowaz.fr/proxy.php?action=ping` dans votre navigateur : la propriété `"failoverEnabled": true` confirme que les deux clés API sont reconnues et prêtes à prendre le relais l'une de l'autre. Vous pouvez également tester les appels réels via `https://audit.sowaz.fr/proxy.php?action=test_ai`.

---

## 🤝 Crédits

Conçu, développé et propulsé par [**sowaz.fr**](https://sowaz.fr) — *Agence Web, Référencement SEO, GEO & Solutions IA à Nantes*.