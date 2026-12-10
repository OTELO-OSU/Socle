import { Alert, Paper } from "@mui/material";
import { RangeeFiltres } from "../composants/Filtres";
import { useMemo } from "react";
import { Carte, Panneau, TableDonnees } from "../composants/Panneaux";
import { Secteurs } from "../composants/Graphiques";
import { vueParts } from "../composants/vues";
import { Grille, Rangee } from "../composants/Grille";
import { compterDistinct, DIMENSIONS_ENQUETE, domaine, enquetesFiltrees, estEnqueteObservatoire, formatNombre, type Contexte } from "../modele";
import { echelleCouleurs, NON_RENSEIGNE } from "../palette";
import { groupesUnites, partsTypes, unitePlateforme, utilisateursParPlateforme } from "../enquete";

export default function PageObservatoires({ ctx }: { ctx: Contexte }) {
    const { donnees, filtres } = ctx;
    const lignes = useMemo(() => enquetesFiltrees(ctx, estEnqueteObservatoire), [ctx]);
    const couleurObs = useMemo(() => echelleCouleurs(domaine(donnees.enquetes.filter(estEnqueteObservatoire), (s) => [s.observatoire ?? NON_RENSEIGNE])), [donnees]);

    const parObservatoire = useMemo(() => [...compterDistinct(lignes, (s) => [s.observatoire ?? NON_RENSEIGNE], (s) => s.reponse).entries()]
        .sort((a, b) => a[0].localeCompare(b[0], "fr")).map(([libelle, valeur]) => ({ libelle, valeur, couleur: couleurObs(libelle) })), [lignes, couleurObs]);
    const parPlateforme = useMemo(() => utilisateursParPlateforme(lignes, ctx), [lignes, ctx]);
    const types = useMemo(() => partsTypes(lignes), [lignes]);
    const commentaires = useMemo(() => {
        const vus = new Set<string>();
        return lignes.filter((s) => s.commentaire && !vus.has(s.reponse) && vus.add(s.reponse));
    }, [lignes]);

    if (!donnees.enquetes.some(estEnqueteObservatoire)) {
        return <Alert severity="info">Aucune réponse rattachée à un observatoire : renseignez la colonne « observatoire » du fichier d'enquête.</Alert>;
    }

    return (
        <>
            <Paper variant="outlined" sx={{ p: 1.5, display: "flex", gap: 1.5, flexWrap: "wrap" }}>
                <RangeeFiltres dimensions={DIMENSIONS_ENQUETE.filter((d) => ["s.observatoire", "s.laboratoire", "s.typeUtilisateur"].includes(d.cle))}
                    lignes={donnees.enquetes.filter(estEnqueteObservatoire)} filtres={filtres} definir={ctx.definir} largeur={220} />
            </Paper>
            <Rangee>
                <Carte valeur={formatNombre(new Set(lignes.map((s) => s.reponse)).size)} libelle="Réponses" />
                <Carte valeur={formatNombre(parObservatoire.length)} libelle="Observatoires" />
                <Carte valeur={formatNombre(commentaires.length)} libelle="Commentaires" />
            </Rangee>
            <Grille colonnes={3}>
                <Panneau titre="Utilisateurs par plateforme" sousTitre="Couleur = UMR de la plateforme" vueTableau={vueParts(parPlateforme, "Plateforme", "Utilisateurs")}>
                    <Secteurs parts={parPlateforme} anneau={false} legende={false} hauteur={280} groupes={groupesUnites(lignes.map((s) => unitePlateforme(s, ctx)), ctx)} selection={filtres["p.plateforme"]} onSelection={(v) => ctx.basculer("p.plateforme", v)} />
                </Panneau>
                <Panneau titre="Utilisateurs par observatoire" vueTableau={vueParts(parObservatoire, "Observatoire", "Répondants")}>
                    <Secteurs parts={parObservatoire} anneau={false} hauteur={300} selection={filtres["s.observatoire"]} onSelection={(v) => ctx.basculer("s.observatoire", v)} />
                </Panneau>
                <Panneau titre="Catégorie d'utilisateurs" vueTableau={vueParts(types, "Type", "Usages")}>
                    <Secteurs parts={types} hauteur={300} selection={filtres["s.typeUtilisateur"]} onSelection={(v) => ctx.basculer("s.typeUtilisateur", v)} />
                </Panneau>
            </Grille>
            <Panneau titre="Commentaires par observatoire" exportable={false}>
                <TableDonnees lignes={commentaires} hauteur={280} colonnes={[
                    { cle: "obs", libelle: "Observatoire", valeur: (s) => s.observatoire },
                    { cle: "commentaire", libelle: "Commentaire", valeur: (s) => s.commentaire },
                ]} />
            </Panneau>
        </>
    );
}
