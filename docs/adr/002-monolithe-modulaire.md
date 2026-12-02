# ADR 002 : Monolithe modulaire plutôt que SCS

- Statut : accepté
- Date : 2026-12-02
- Source : `plan.md` (comparatif SCS / monolithe / hybride)

## Contexte

Trois options : (a) Self-Contained Systems par domaine, (b) monolithe modulaire strict, (c) hybride avec le site invité à part. Contraintes : développeur solo + agents, exploitation chez Infomaniak sur 2 VM, droits et multi-mariages à résoudre en un seul endroit, UI unifiée (⌘K, panneaux).

## Décision

**(b) Monolithe modulaire**, avec l'esprit SCS à coût quasi nul :

- un dossier par domaine, `app/Domains/<Domaine>/{Public,Internal}`, plus un noyau `Core` ;
- un domaine n'importe que le `Public` d'un autre domaine (et `Core`), imposé par un test d'architecture (tâche 13) ;
- le site invité reste une entrée Vite et un groupe de routes séparés, déployable comme conteneur distinct de la même image.

## Conséquences

- Un repo, un contexte, une base, un résolveur de mariage et de droits ; jointures et transactions simples.
- Risque d'érosion des frontières : tests d'architecture dès la tâche 13.
- Extractions possibles plus tard : site invité, médiathèque / IA photos.
