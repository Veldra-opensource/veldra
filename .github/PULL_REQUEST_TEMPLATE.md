## Description

<!-- Décrivez le changement et pourquoi il est nécessaire. -->

## Type de changement

- [ ] Correction de bug
- [ ] Nouvelle fonctionnalité
- [ ] Refactoring
- [ ] Documentation

## Checklist

- [ ] `php tests/run.php` passe
- [ ] Requêtes préparées uniquement (jamais de concaténation SQL)
- [ ] Sorties échappées dans les vues (`e()`)
- [ ] Token CSRF sur tout formulaire mutant
- [ ] Politique Zero Log respectée (aucune donnée utilisateur journalisée)
- [ ] Aucun secret committé (`.env`, `DEPLOYER.md` exclus)
