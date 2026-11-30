/**
 * Applique la rétraction de la barre latérale avant le premier rendu.
 *
 * Chargé dans le <head> en script classique (non différé) : sans lui, la
 * préférence mémorisée serait appliquée par le module ui.js après le premier
 * affichage, et la barre clignoterait entre son état étendu et son état
 * rétracté à chaque chargement de page.
 *
 * L'attribut est porté par <html>, qui existe dès le début du document ; le
 * CSS cible `html[data-sidebar-collapsed] .sidebar`. Sur écran étroit, la
 * rétraction n'a pas lieu d'être : le panneau superposé garde sa pleine
 * largeur, et le CSS de la media query le garantit.
 */
(function () {
    if (window.matchMedia('(min-width: 64rem)').matches
        && localStorage.getItem('veldra.sidebar.collapsed') === 'true') {
        document.documentElement.dataset.sidebarCollapsed = 'true';
    }
})();