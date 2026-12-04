# Niveaux CSS et qualification

[English](../css-levels.md)

La version 0.6 constitue une **base native HTML/CSS vers PDF encore incomplète**. Elle ne revendique pas une prise en charge complète de CSS1, CSS2, CSS 2.1 ou « CSS3 ». Accepter le nom d’une propriété ne prouve pas que toutes ses valeurs, ses éléments d’application, son héritage, ses interactions de mise en page et ses règles d’erreur fonctionnent.

Le travail suit cet ordre :

1. Inventorier et qualifier CSS1, notamment ses propriétés, sélecteurs, cascade, héritage, formatage, sélection des polices, unités, reprise après erreur, imports et comportement du fond de page.
2. Étudier les ajouts du CSS2 historique et leur portée une fois l’étape CSS1 qualifiée.
3. Terminer les corrections et définitions révisées de CSS 2.1, en vérifiant les régressions des étapes précédentes.
4. Choisir les modules CSS ultérieurs selon leur propre version et leurs exigences applicables. Un module de niveau 3 ou 4 ne signifie pas que tout CSS est implémenté.

Il s’agit d’un ordre d’implémentation et de revue, sans reproduire volontairement des erreurs anciennes. Les recommandations historiques [CSS1](https://www.w3.org/TR/2008/REC-CSS1-20080411/) et [CSS2](https://www.w3.org/TR/2008/REC-CSS2-20080411/) renvoient les implémenteurs aux définitions communes corrigées dans CSS 2.1. La recommandation [CSS 2.1](https://www.w3.org/TR/2011/REC-CSS2-20110607/) remplace CSS2 et identifie les fonctionnalités modifiées ou retirées. Le [CSS Snapshot 2025](https://www.w3.org/TR/2025/NOTE-css-2025-20250918/) rassemble les spécifications ultérieures développées séparément ; il ne remplace pas leurs exigences individuelles.

Le [registre de couverture](../../resources/css-coverage.json), exploitable par les outils, inventorie actuellement **53 noms de propriétés CSS1 et neuf groupes de comportements**. Ses 62 entrées comptent 55 états `partial` et 7 états `unsupported` ; aucune n’est entièrement qualifiée. L’inventaire des noms de propriétés est complet. La qualification par valeur et contexte ne l’est pas. Les inventaires CSS2, CSS 2.1 et modules ultérieurs restent incomplets, et toutes les étapes portent `claimedComplete: false`.

Chaque entrée possède un identifiant stable, une référence normative, une note de portée et des chemins de tests réels. Les propriétés indiquent aussi une valeur témoin et un contexte HTML. `partial` signifie qu’un sous-ensemble documenté existe ; `unsupported` indique que la fonctionnalité recensée manque. Un futur état `implemented` demandera encore une qualification indépendante. `validated` est réservé à une exigence qualifiée, avec ses valeurs et contextes. Modifier une étiquette ne suffit pas à qualifier un niveau.

Les [tests paramétrés des propriétés](../../tests/Css/Css1RegistryTest.php) analysent chaque échantillon avec un jeu de polices Noto fourni explicitement. Un échantillon partiel doit produire le champ calculé attendu sans diagnostic. Un échantillon non pris en charge doit lever `UnsupportedFeature` avec la politique par défaut. Le témoin `vertical-align` utilise une cellule de tableau valide : cette extension ne démontre **pas** la prise en charge de l’alignement inline de CSS1. Ces tests ne rendent pas toutes les propriétés, n’énumèrent pas toutes leurs valeurs légales et n’établissent pas une conformité. Les autres tests de cascade, analyse, mise en page, polices, PDF et navigateurs apportent des preuves supplémentaires avec leurs propres limites.

Pour vérifier le registre et les fichiers référencés :

```sh
python3 tools/check_css_coverage.py --report _build/css-coverage.json
python3 tools/test_css_coverage.py
```

Un registre cohérent mais incomplet renvoie le code 0 avec `status: "pass"`, `incomplete: true`, `complete: false` et `witnessesAreFullQualification: false`. Ce résultat concerne la cohérence des déclarations. L’outil n’exécute pas les tests PHP, ne rend pas les PDF et ne remplace pas les reçus de qualification.

Une version souhaitant revendiquer une étape complète doit ajouter cette vérification bloquante :

```sh
python3 tools/check_css_coverage.py --require-stage css1 --report _build/css1-gate.json
```

Pour la version 0.6, **le code 1 et `status: "incomplete"` sont le résultat attendu**. Les constructions normales peuvent publier cette base partielle présentée honnêtement ; elles ne doivent pas assimiler sa publication à une qualification CSS1 complète. La vérification d’étape est obligatoire pour formuler cette revendication, pas une option permettant de masquer une conformité échouée.

L’outil refuse les identifiants dupliqués, propriétés CSS1 manquantes ou remplacées, états inconnus, tests absents, chemins extérieurs au dépôt et revendications prématurées. Une étape complète exige un inventaire complet non vide, toutes ses exigences `validated`, un reçu complet dont l’empreinte concorde et qui couvre valeurs et contextes, ainsi que la qualification des étapes précédentes. Un reçu de simple témoin d’analyse est explicitement insuffisant. Les [tests négatifs](../../tools/test_css_coverage.py) vérifient ces distinctions, y compris le vrai code de sortie non nul de la commande pour CSS1 incomplet.

La qualification future devra détailler les valeurs et contextes de chaque propriété, inclure les entrées valides et invalides, l’héritage et les interactions des raccourcis, comparer des preuves indépendantes de mise en page et de rendu, puis conserver les reçus de versions exactes. Par exemple, `margin-top: 6pt` et la fusion de marges positives ne démontrent pas les marges négatives, en pourcentage ou `auto` ; un témoin réussi de fond html/body ne qualifie pas tous les contextes du fond de page ; l’appariement des polices sur des faces étiquetées par l’appelant ne qualifie ni la taille de police nulle, ni l’unité `ex`, ni le symbole de caractère manquant. Ces lacunes restent visibles dans le registre jusqu’à la fin de leur implémentation et de leur validation.


Le jalon 0.6 ajoute transformation de casse héritée, décorations propagées et
justification entre les mots. Le texte Unicode source reste disponible
indépendamment des glyphes dessinés. Le [témoin de formatage](css1.md#formatage-du-texte)
ajoute des mesures PDF et navigateur indépendantes ; `text-transform` devient
`partial`, sans promouvoir aucune exigence à une qualification complète.

Le jalon 0.5 parcourt le chapitre des polices de CSS1 (section 5.2), illustré
dans les [exemples CSS1](css1.md) : toutes les valeurs de `font-size`,
`font-weight`, `font-style`, `font-variant` et du raccourci `font` sont acceptées,
sauf la taille nulle, une taille supérieure à 1000pt et l’unité `ex` ; les faces sont appariées dans l’ordre
style, variante, graisse sur la liste de familles ; un caractère sans glyphe se
replie sur la famille suivante. Quand CSS1 et CSS 2.1 définissent différemment
une fonctionnalité, CSS 2.1 est suivi, comme le demande la note de statut de
CSS1 : table `bolder`/`lighter` et sélection des graisses manquantes. Sept écarts
sont affirmés par les oracles au lieu d’être masqués, et les exemples CSS1 les
énumèrent. Deux d’entre eux sont des conventions de taille et d’appariement.
`larger` et
`smaller` appliquent le rapport fixe que calculent les deux navigateurs témoins et
qu’autorise CSS Fonts 4, non le pas de table de l’exemple de CSS1. Une famille
sans le style demandé est ignorée, comme l’exigent CSS1 et CSS 2.1, alors que les
navigateurs témoins restent dans cette famille. `font-variant` passe de
`unsupported` à `partial`, de même que l’appariement des polices ; aucune entrée
ne devient `validated`.

Le jalon 0.4 avait ajouté espacements signés des mots/lettres et retrait de
première ligne. Restent les autres contextes de boîtes/fonds/listes, les unités et les
pourcentages. Les flottants demandent encore largeur intrinsèque et pagination.
La qualification de release identifie le candidat exact ; les comptes du registre
ne remplacent pas ses reçus.
