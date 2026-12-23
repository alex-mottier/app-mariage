# Procédure en cas de fuite de données

S'applique à toute violation de la sécurité des données personnelles : accès non autorisé, perte, divulgation ou altération (art. 24 nLPD, art. 33 et 34 RGPD). Registre des traitements : [registre-traitements.md](registre-traitements.md).

## Délais

| Autorité ou personne                                                     | Quand                                    | Condition                                                                                           |
| ------------------------------------------------------------------------ | ---------------------------------------- | --------------------------------------------------------------------------------------------------- |
| Préposé fédéral à la protection des données et à la transparence (PFPDT) | Dès que possible                         | Risque élevé pour la personnalité ou les droits fondamentaux des personnes concernées               |
| Autorité de contrôle de l'UE concernée                                   | 72 heures après la prise de connaissance | Violation susceptible d'engendrer un risque pour des personnes de l'UE (invités résidant dans l'UE) |
| Mariés (responsables du traitement)                                      | Sans délai, avant toute autre annonce    | Toute violation touchant leur mariage : la plateforme est sous-traitante                            |
| Personnes concernées                                                     | Dès que possible                         | Risque élevé, ou demande du PFPDT                                                                   |

## Étapes

1. **Constater et horodater.** Noter l'heure de prise de connaissance, la source (alerte, signalement, journal) et qui l'a constatée. Le délai de 72 h court à partir de là.
2. **Contenir.** Révoquer les jetons et liens d'accès concernés, tourner les secrets exposés (S3, SMTP, DNS, `APP_KEY`), couper l'accès fautif. Pour la clé santé : procédure de rechiffrement (sante-chiffrement.md).
3. **Évaluer.** Mariages touchés, catégories de données (santé : risque élevé d'office), nombre de personnes, durée, données lisibles ou chiffrées. S'appuyer sur `audit_events` et `access_logs`.
4. **Prévenir les mariés concernés**, avec les faits connus et les mesures prises.
5. **Notifier les autorités** selon le tableau ci-dessus, avec : nature de la violation, catégories et nombre approximatif de personnes et de données, conséquences probables, mesures prises ou prévues, contact. Une notification incomplète vaut mieux qu'en retard ; compléter ensuite.
6. **Informer les personnes concernées** si le risque est élevé : langage clair, ce qui s'est passé, ce qu'elles peuvent faire, contact.
7. **Documenter** dans le registre des violations (ci-dessous), même si aucune notification n'est faite.
8. **Corriger et clore** : cause racine, correctif, test de non-régression, mise à jour du registre des traitements si besoin.

## Contacts

| Qui                          | Contact                                                                                       |
| ---------------------------- | --------------------------------------------------------------------------------------------- |
| PFPDT                        | https://www.edoeb.admin.ch (formulaire d'annonce d'une violation de la sécurité des données)  |
| Autorité UE                  | Celle du pays de résidence des personnes touchées (liste : https://edpb.europa.eu)            |
| Infomaniak (hébergeur)       | Console client, support d'urgence du compte                                                   |
| Responsable de la plateforme | Alexandre Mottier : coordonnées à renseigner avant l'ouverture aux mariages d'amis (tâche 45) |

## Registre des violations

Une ligne par incident : date de constatation, description, données et personnes touchées, mesures, notifications (qui, quand), clôture.

| Date             | Description | Touchés | Mesures | Notifications | Clôture |
| ---------------- | ----------- | ------- | ------- | ------------- | ------- |
| (aucun incident) |             |         |         |               |         |
