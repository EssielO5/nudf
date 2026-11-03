```
Version      : 1.0
Auteur       : Propriétaire (décision), agent (intégration)
Date         : 2026-11-03
Statut       : Accepté
Immuable     : Oui (cf. APC §15 + ADR-000c)
Source       : revue du lot écran restaurateur (#36, décisions propriétaire 2026-11-03), US 27 du parent #25
```

# ADR-014 : écrans à lien porteur, SEO Lighthouse non applicable

## Titre
**Pages `noindex` par exigence : le score SEO Lighthouse ne s'applique pas ; ≥ 90 exigé sur performance, accessibilité et bonnes pratiques.**

## Contexte
L'écran restaurateur s'ouvre par lien magique, qui est un secret porteur
(US 27 du parent #25). La page est donc `noindex, nofollow, nocache`, avec
`no-referrer`, `no-store` et `X-Robots-Tag` (ticket #34). Lighthouse mobile
pénalise mécaniquement le SEO de ces pages (audit `is-crawlable` en échec) :
la mesure du lot #36 (93/100/100/60) montre un 60 qui est exactement le
comportement voulu. Sans ADR, l'AC #36 (≥ 90 sur les 4 catégories) reste non
conforme et la dérogation n'est tracée que dans le CHANGELOG, alors que
`AGENTS.md` §3 exige une justification écrite avec périmètre pour toute
dérogation.

## Décision
1. Les écrans ouverts par lien porteur (`/fr/r/{slug}` et tout écran suivant
   du même type) restent `noindex` par conception : un secret partageable ne
   doit jamais être indexé.
2. Le critère Lighthouse de ces écrans porte sur 3 catégories :
   performance ≥ 90, accessibilité ≥ 90, bonnes pratiques ≥ 90. Le score SEO
   est constaté à titre informatif mais n'est pas bloquant.
3. L'AC Lighthouse du ticket #36 est amendé en ce sens. Tout nouvel écran
   public et indexable garde le seuil sur les 4 catégories.

## Conséquences
- **Positives** : critère d'acceptation atteignable sans affaiblir le secret ;
  périmètre de dérogation explicite et borné aux écrans à lien porteur.
- **Négatives** : aucune régression SEO ne sera détectée par Lighthouse sur
  ces écrans (aucun enjeu : ils ne doivent pas être trouvables).
- **Permanentes** : lever le `noindex` d'un écran à lien porteur, ou appliquer
  ce régime à une page publique, demande un nouvel ADR.

## Alternatives rejetées
- *Forcer SEO ≥ 90 en levant le `noindex`* : rejeté, cela exposerait des
  secrets porteurs aux moteurs de recherche.
- *Dérogation sans ADR (CHANGELOG seul)* : rejeté, `AGENTS.md` §3 impose une
  justification écrite avec périmètre pour toute dérogation.

## Notes
- Ne modifie aucun ADR existant (immuables, cf. ADR-000c).
