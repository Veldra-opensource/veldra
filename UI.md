# Veldra — Interface utilisateur

## Vision

Créer une interface futuriste.

Le site doit donner la sensation d'utiliser une application premium.

Aucun écran vide.

Aucun composant daté.

Créer une identité graphique unique.

---

## Style

Inspirations :

- GitHub
- Discord
- Linear
- Apple
- Material Design 3
- Steam
- Raycast

Ne jamais copier.

---

## Animations

Chaque interaction doit posséder une animation.

Exemples :

- Hover
- Focus
- Click
- Fade
- Slide
- Zoom
- Ripple
- Glow
- Glassmorphism
- Skeleton Loading
- Loading Progress
- Animated Counters
- Animated Charts
- Floating Cards
- Animated Notifications
- Animated Sidebar
- Animated Navbar
- Animated Search
- Animated Modals

Toutes les animations doivent être fluides (60 FPS si possible).

Respecter la préférence système « réduire les animations » (`prefers-reduced-motion`).

---

## Responsive

Le site doit fonctionner parfaitement sur :

- Mobile
- Tablette
- Laptop
- Desktop
- 4K
- Ultra Wide

Aucun débordement.

Aucun composant cassé.

---

## Composants

Créer une bibliothèque complète.

- Boutons
- Cards
- Forms
- Inputs
- Dropdowns
- Modals
- Tabs
- Badges
- Tags
- Breadcrumbs
- Pagination
- Sidebar
- Navbar
- Footer
- Charts
- Alerts
- Toasts
- Accordions
- Timeline
- Tooltips
- Avatars
- Loader
- Skeleton
- Progress

Chaque composant possède :

- plusieurs variantes
- plusieurs tailles
- états (hover, active, disabled, loading, focus)
- accessibilité clavier
- couleurs via variables CSS

---

## Couleurs

Créer un système de design tokens.

Variables CSS uniquement.

Support du mode sombre et clair.

Contrastes conformes WCAG.

---

## UX

Limiter le nombre de clics.

Afficher des retours visuels immédiats.

Toujours expliquer les erreurs.

Créer des messages compréhensibles.

Les formulaires doivent valider en temps réel.

Ne jamais bloquer inutilement l'utilisateur.

Prévoir une palette de commandes (Ctrl+K), des raccourcis clavier, des favoris, un tableau de bord personnalisable et un centre de notifications.

---

## Pages d'erreur

Les quatre vues d'erreur (`generic`, `403`, `404`, `500`) affichent un message clair et deux issues : l'accueil et le catalogue. Aucune trace technique n'est montrée hors debug, et jamais sur une 4xx.

La 404 porte un décor animé (`errors.css`) :

| Couche | Élément | Animé par |
|---|---|---|
| Fond | Essaim de particules reliées + paquets « torrent » flottants | `error-404.js` (canvas) |
| Arrière-plan | Dragon en chaîne de segments (tête, ailerons, épines) qui ondule sans fin sur une trajectoire de Lissajous | `dragon.js` |
| Premier plan | Code « 404 » brouillé, message, recherche de seeders, actions | CSS |

La préférence « réduire les animations » (site ou système) fige tout : le canvas s'affiche en image fixe, le dragon est déployé une fois puis laissé immobile.

---

## Le dragon

Décor partagé, décrit par trois fichiers : le partiel `partials/dragon.php` (motifs SVG), `dragon.css` (teintes et placement) et `dragon.js` (mouvement). Le markup ne porte que des classes : les teintes viennent des tokens, donc le dragon suit le thème du membre.

Il se glisse dans n'importe quel conteneur positionné et se tient toujours derrière le contenu, sans jamais capter le pointeur. On le trouve sur la 404 et sur toutes les pages d'authentification (connexion, inscription, récupération de compte).

Sa discrétion se règle par conteneur, sans toucher au dragon :

```css
.auth-backdrop { --dragon-opacity: 0.3; }
```
