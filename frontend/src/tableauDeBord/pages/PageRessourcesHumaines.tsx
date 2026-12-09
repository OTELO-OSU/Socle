import { Alert, Box, Paper } from "@mui/material";
import { useMemo, useState } from "react";
import { Carte, Indisponible, Panneau, TableDonnees } from "../composants/Panneaux";
import { BarresEmpilees, Pyramide, Secteurs } from "../composants/Graphiques";
import { vueParts, vueSeries } from "../composants/vues";
import { ChoixBoutons, FiltreIntervalle, RangeeFiltres } from "../composants/Filtres";
import { Grille, Rangee } from "../composants/Grille";
import { classeAge, DIMENSIONS_PERSONNEL, domaine, formatNombre, regrouper, somme, type Contexte } from "../modele";
import { AUTRES, NON_RENSEIGNE } from "../palette";
import type { TdbPersonnel } from "../types";
import { couleurLegendeRH, COULEURS_GENRE, LEGENDES_RH, personnelsFiltres, valeurLegendeRH, type LegendeRH } from "../rh";

export default function PageRessourcesHumaines({ ctx }: { ctx: Contexte }) {
    const { donnees, filtres, intervalles } = ctx;
    const [legende, setLegende] = useState<LegendeRH>("genre");
    const [unite, setUnite] = useState<"effectif" | "etp">("effectif");
    const sensibles = donnees.meta.donneesRhSensibles;
    const avecGenre = donnees.personnels.some((r) => r.genre !== null);
    const avecAge = donnees.personnels.some((r) => r.age !== null);

    const personnelsPlateformes = useMemo(() => donnees.personnels.filter((r) => ctx.idsPlateformes.has(r.plateformeId)), [donnees, ctx.idsPlateformes]);
    const personnels = useMemo(() => personnelsFiltres(ctx), [ctx]);
    // Légende « Genre » proposée seulement si la sélection en contient (ex. : pas pour les seules plateformes moissonnées)
    const genreDansSelection = personnels.some((r) => r.genre !== null);
    const legendes = LEGENDES_RH.filter((l) => sensibles && avecGenre && genreDansSelection ? true : l.valeur !== "genre");
    const legendeEffective = legendes.some((l) => l.valeur === legende) ? legende : "statut";
    const legendeActive = LEGENDES_RH.find((l) => l.valeur === legendeEffective)!;

    const mesure = (lignes: TdbPersonnel[]) => unite === "etp" ? somme(lignes, (r) => r.etp) : new Set(lignes.map((r) => r.personne)).size;
    const formatMesure = (v: number) => unite === "etp" ? formatNombre(v, 1) : formatNombre(v);

    const domaineLegende = useMemo(() => domaine(donnees.personnels, (r) => [valeurLegendeRH(r, legendeEffective, ctx)]),
        // eslint-disable-next-line react-hooks/exhaustive-deps
        [donnees, legendeEffective]);
    const couleurLegende = useMemo(() => couleurLegendeRH(legendeEffective, domaineLegende, ctx), [legendeEffective, domaineLegende, ctx]);

    const parCorps = useMemo(() => {
        const corps = domaine(personnels, (r) => [r.corps ?? NON_RENSEIGNE]).sort((a, b) => a === NON_RENSEIGNE ? 1 : b === NON_RENSEIGNE ? -1 : a.localeCompare(b, "fr"));
        const groupes = [...new Set(personnels.map((r) => regrouper(valeurLegendeRH(r, legendeEffective, ctx), domaineLegende)))];
        const ordre = [...domaineLegende, AUTRES];
        groupes.sort((a, b) => ordre.indexOf(a) - ordre.indexOf(b));
        const series = groupes.map((g) => ({
            libelle: g,
            couleur: couleurLegende(g),
            valeurs: corps.map((c) => mesure(personnels.filter((r) => (r.corps ?? NON_RENSEIGNE) === c && regrouper(valeurLegendeRH(r, legendeEffective, ctx), domaineLegende) === g))),
        }));
        return { categories: corps, series };
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [personnels, legendeEffective, domaineLegende, couleurLegende, unite]);

    const pyramide = useMemo(() => {
        const avec = personnels.filter((r) => r.age !== null && r.genre !== null);
        const classes = [...new Set(avec.map((r) => classeAge(r.age)))].sort().reverse();
        const compte = (g: string, c: string) => mesure(avec.filter((r) => r.genre === g && classeAge(r.age) === c));
        return { classes, hommes: classes.map((c) => compte("H", c)), femmes: classes.map((c) => compte("F", c)) };
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [personnels, unite]);

    const parGenre = useMemo(() => (["F", "H"] as const).map((g) => ({
        libelle: g, couleur: COULEURS_GENRE[g], valeur: mesure(personnels.filter((r) => r.genre === g)),
        // eslint-disable-next-line react-hooks/exhaustive-deps
    })), [personnels, unite]);

    const ages = personnels.filter((r) => r.age !== null);
    const agesUniques = new Map(ages.map((r) => [r.personne, r.age!]));
    const ageMoyen = agesUniques.size ? [...agesUniques.values()].reduce((a, b) => a + b, 0) / agesUniques.size : null;
    const bornesAge = useMemo(() => {
        const a = donnees.personnels.map((r) => r.age).filter((v): v is number => v !== null);
        return a.length ? [Math.min(...a), Math.max(...a)] as [number, number] : null;
    }, [donnees]);

    const messageSensible = !sensibles
        ? "Le genre et l'âge ne sont visibles que par les administrateurs et la direction de l'OSU."
        : "Aucune donnée de genre ou d'âge : importez le fichier « personnels » dans Admin › Tableaux de bord.";

    return (
        <>
            <Paper variant="outlined" sx={{ p: 1.5, display: "flex", gap: 1.5, flexWrap: "wrap", alignItems: "center" }}>
                <RangeeFiltres dimensions={DIMENSIONS_PERSONNEL.filter((d) => d.cle !== "r.genre" || (sensibles && avecGenre))} lignes={personnelsPlateformes} filtres={filtres} definir={ctx.definir} largeur={190} />
                <FiltreIntervalle libelle="ETP consacré" min={0} max={1} pas={0.05} valeur={intervalles["r.etp"]} onChange={(v) => ctx.definirIntervalle("r.etp", v)} format={(v) => formatNombre(v, 2)} largeur={200} />
                {bornesAge && <FiltreIntervalle libelle="Âge" min={bornesAge[0]} max={bornesAge[1]} valeur={intervalles["r.age"]} onChange={(v) => ctx.definirIntervalle("r.age", v)} largeur={200} />}
                <ChoixBoutons libelle="Unité" options={[{ valeur: "effectif", libelle: "Nombre de personnes" }, { valeur: "etp", libelle: "Total ETP" }]} valeur={unite} onChange={setUnite} />
            </Paper>
            <Rangee>
                <Carte valeur={formatNombre(new Set(personnels.map((r) => r.personne)).size)} libelle="Personnes" />
                <Carte valeur={formatNombre(somme(personnels, (r) => r.etp), 1)} libelle="ETP / an" />
                {sensibles && <Carte valeur={ageMoyen !== null ? formatNombre(ageMoyen, 1) : "—"} libelle="Âge moyen" />}
            </Rangee>
            {!avecAge && sensibles && <Alert severity="info">{messageSensible}</Alert>}
            {sensibles && (avecAge || avecGenre) && ctx.plateformes.some((p) => p.instance !== null) && (
                <Alert severity="info">Genre et âge : personnels des plateformes de cette instance uniquement (ces données ne sont pas partagées entre instances).</Alert>
            )}
            <Panneau
                titre={`${unite === "etp" ? "ETP" : "Personnes"} par corps`}
                sousTitre="Cliquez sur une barre pour filtrer le corps"
                actions={<ChoixBoutons libelle="Légende" options={legendes} valeur={legendeEffective} onChange={setLegende} />}
                vueTableau={vueSeries(parCorps.categories, parCorps.series, "Corps", formatMesure)}
            >
                <BarresEmpilees categories={parCorps.categories} series={parCorps.series} format={formatMesure} hauteur={340}
                    selectionCategories={filtres["r.corps"]} selectionSeries={filtres[legendeActive.cle]} onCategorie={(c) => ctx.basculer("r.corps", c)} />
            </Panneau>
            <Grille colonnes={2}>
                <Panneau titre="Pyramide des âges" sousTitre="Hommes à gauche, femmes à droite, par classe de 5 ans"
                    vueTableau={sensibles && avecAge ? vueSeries(pyramide.classes, [{ libelle: "Hommes", valeurs: pyramide.hommes, couleur: "" }, { libelle: "Femmes", valeurs: pyramide.femmes, couleur: "" }], "Classe d'âge", formatMesure) : undefined}>
                    {sensibles && avecAge ? <Pyramide classes={pyramide.classes} hommes={pyramide.hommes} femmes={pyramide.femmes} /> : <Indisponible message={messageSensible} />}
                </Panneau>
                <Panneau titre="Répartition par genre" vueTableau={sensibles && avecGenre ? vueParts(parGenre, "Genre", unite === "etp" ? "ETP" : "Personnes", formatMesure) : undefined}>
                    {sensibles && avecGenre
                        ? <Secteurs parts={parGenre} format={formatMesure} selection={filtres["r.genre"]} onSelection={(v) => ctx.basculer("r.genre", v)} hauteur={300} />
                        : <Indisponible message={messageSensible} />}
                </Panneau>
            </Grille>
            <Panneau titre="Personnels des plateformes" sousTitre="Une ligne par personne et par plateforme (sans nom)" exportable={false}>
                <Box>
                    <TableDonnees lignes={personnels} hauteur={320} colonnes={[
                        { cle: "plateforme", libelle: "Plateforme", valeur: (r) => ctx.plateformesParId.get(r.plateformeId)?.nom ?? null },
                        { cle: "statut", libelle: "Statut", valeur: (r) => r.statut },
                        { cle: "corps", libelle: "Corps", valeur: (r) => r.corps },
                        { cle: "bap", libelle: "BAP", valeur: (r) => r.bap },
                        { cle: "emploi", libelle: "Emploi type", valeur: (r) => r.emploiType },
                        { cle: "employeur", libelle: "Employeur", valeur: (r) => r.employeur },
                        { cle: "etp", libelle: "ETP", valeur: (r) => r.etp, numerique: true, format: (v) => formatNombre(v, 2) },
                    ]} />
                </Box>
            </Panneau>
        </>
    );
}
