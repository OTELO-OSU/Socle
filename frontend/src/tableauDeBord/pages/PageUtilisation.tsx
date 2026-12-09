import { Paper } from "@mui/material";
import { useMemo } from "react";
import { Carte, Panneau, TableDonnees } from "../composants/Panneaux";
import { Secteurs } from "../composants/Graphiques";
import { vueParts } from "../composants/vues";
import { RangeeFiltres } from "../composants/Filtres";
import { Grille, Rangee } from "../composants/Grille";
import { compterDistinct, DIMENSIONS_ENQUETE, domaine, enquetesFiltrees, formatNombre, type Contexte } from "../modele";
import { NON_RENSEIGNE } from "../palette";
import { AucuneEnquete } from "./communEnquete";
import { groupesUnites, partsTypes, unitePlateforme, utilisateursParPlateforme } from "../enquete";

export default function PageUtilisation({ ctx }: { ctx: Contexte }) {
    const { donnees, filtres } = ctx;
    const lignes = useMemo(() => enquetesFiltrees(ctx), [ctx]);
    const reponses = new Set(lignes.map((s) => s.reponse));

    const profils = useMemo(() => {
        const m = compterDistinct(lignes, (s) => [s.profil ?? NON_RENSEIGNE], (s) => s.reponse);
        return domaine(donnees.enquetes, (s) => [s.profil ?? NON_RENSEIGNE]).slice(0, 5).map((p) => [p, m.get(p) ?? 0] as const);
    }, [lignes, donnees]);

    const couleurLabo = ctx.couleurUnite;
    const affiliation = useMemo(() => {
        const m = compterDistinct(lignes, (s) => [s.equipe ?? s.laboratoire ?? NON_RENSEIGNE], (s) => s.reponse);
        const labo = new Map(lignes.map((s) => [s.equipe ?? s.laboratoire ?? NON_RENSEIGNE, s.laboratoire ?? NON_RENSEIGNE]));
        return [...m.entries()].sort((a, b) => (labo.get(a[0]) ?? "").localeCompare(labo.get(b[0]) ?? "", "fr") || b[1] - a[1])
            .map(([libelle, valeur]) => ({ libelle, valeur, couleur: couleurLabo(labo.get(libelle) ?? NON_RENSEIGNE) }));
    }, [lignes, couleurLabo]);

    const parPlateforme = useMemo(() => utilisateursParPlateforme(lignes, ctx), [lignes, ctx]);
    const types = useMemo(() => partsTypes(lignes), [lignes]);
    const commentaires = useMemo(() => {
        const vus = new Set<string>();
        return lignes.filter((s) => s.commentaire && !vus.has(s.reponse) && vus.add(s.reponse));
    }, [lignes]);

    return (
        <>
            <AucuneEnquete ctx={ctx} />
            <Paper variant="outlined" sx={{ p: 1.5, display: "flex", gap: 1.5, flexWrap: "wrap" }}>
                <RangeeFiltres dimensions={DIMENSIONS_ENQUETE.filter((d) => d.cle !== "s.observatoire")} lignes={donnees.enquetes} filtres={filtres} definir={ctx.definir} largeur={190} />
            </Paper>
            <Rangee>
                <Carte valeur={formatNombre(reponses.size)} libelle="Réponses" />
                {profils.map(([p, n]) => <Carte key={p} valeur={formatNombre(n)} libelle={p} />)}
                <Carte valeur={formatNombre(commentaires.length)} libelle="Commentaires" />
            </Rangee>
            <Grille colonnes={3}>
                <Panneau titre="Affiliation des répondants" sousTitre="Laboratoire – équipe / thème / axe (couleur = laboratoire)" vueTableau={vueParts(affiliation, "Équipe", "Répondants")}>
                    <Secteurs parts={affiliation} anneau={false} legende={false} hauteur={280} groupes={groupesUnites(lignes.map((s) => s.laboratoire ?? NON_RENSEIGNE), ctx)} selection={filtres["s.equipe"]} onSelection={(v) => ctx.basculer("s.equipe", v)} />
                </Panneau>
                <Panneau titre="Utilisateurs par plateforme" sousTitre="Répondants distincts (couleur = UMR de la plateforme)" vueTableau={vueParts(parPlateforme, "Plateforme", "Utilisateurs")}>
                    <Secteurs parts={parPlateforme} anneau={false} legende={false} hauteur={280} groupes={groupesUnites(lignes.map((s) => unitePlateforme(s, ctx)), ctx)} selection={filtres["p.plateforme"]} onSelection={(v) => ctx.basculer("p.plateforme", v)} />
                </Panneau>
                <Panneau titre="Catégorie d'utilisateurs" sousTitre="Couples répondant × plateforme" vueTableau={vueParts(types, "Type", "Usages")}>
                    <Secteurs parts={types} hauteur={300} selection={filtres["s.typeUtilisateur"]} onSelection={(v) => ctx.basculer("s.typeUtilisateur", v)} />
                </Panneau>
            </Grille>
            <Panneau titre="Commentaires des répondants" exportable={false}>
                <TableDonnees lignes={commentaires} hauteur={300} colonnes={[
                    { cle: "reponse", libelle: "Réponse", valeur: (s) => s.reponse },
                    { cle: "labo", libelle: "Laboratoire", valeur: (s) => s.laboratoire },
                    { cle: "profil", libelle: "Profil", valeur: (s) => s.profil },
                    { cle: "statut", libelle: "Statut", valeur: (s) => s.statut },
                    { cle: "commentaire", libelle: "Commentaire", valeur: (s) => s.commentaire },
                ]} />
            </Panneau>
        </>
    );
}
