import { Box, Paper, ToggleButton, ToggleButtonGroup, Typography } from "@mui/material";
import { useMemo, useState } from "react";
import { Carte, Panneau, TableDonnees } from "../composants/Panneaux";
import { BarresEmpilees, Secteurs } from "../composants/Graphiques";
import { vueParts, vueSeries } from "../composants/vues";
import { ChoixBoutons, FiltreIntervalle, RangeeFiltres } from "../composants/Filtres";
import { Grille, Rangee } from "../composants/Grille";
import {
    agreger, correspond, dansIntervalle, DIMENSIONS_EQUIPEMENT, domaine, formatEuros, formatNombre, formatPourcent,
    regrouper, somme, TRANCHES_COUT, type Contexte,
} from "../modele";
import { AUTRES, echelleCouleurs, NON_RENSEIGNE } from "../palette";
import type { TdbEquipement } from "../types";

type Legende = "unite" | "financeur" | "modeAcces" | "marque";
const LEGENDES: { valeur: Legende; libelle: string; cle: string }[] = [
    { valeur: "unite", libelle: "UMR / UAR", cle: "p.unite" },
    { valeur: "financeur", libelle: "Financeurs / acheteurs", cle: "e.financeur" },
    { valeur: "modeAcces", libelle: "Accès", cle: "e.modeAcces" },
    { valeur: "marque", libelle: "Marque", cle: "e.marque" },
];

export default function PageEquipements({ ctx }: { ctx: Contexte }) {
    const { donnees, idsPlateformes, plateformesParId, filtres, intervalles } = ctx;
    const [legende, setLegende] = useState<Legende>("unite");

    const uniteDe = (e: TdbEquipement) => plateformesParId.get(e.plateformeId)?.unite ?? NON_RENSEIGNE;
    const valeursLegende = (e: TdbEquipement): string[] => {
        switch (legende) {
            case "unite": return [uniteDe(e)];
            case "financeur": return e.financeurs.length ? [e.financeurs[0]] : [NON_RENSEIGNE];
            case "modeAcces": return [e.modeAcces ?? NON_RENSEIGNE];
            case "marque": return [e.marque ?? NON_RENSEIGNE];
        }
    };

    // Bornes des curseurs sur l'ensemble des équipements (stables)
    const bornes = useMemo(() => {
        const couts = donnees.equipements.map((e) => e.cout).filter((v): v is number => v !== null);
        const annees = donnees.equipements.map((e) => e.annee).filter((v): v is number => v !== null);
        return {
            cout: [0, Math.ceil(Math.max(0, ...couts) / 1000) * 1000] as [number, number],
            annee: [Math.min(...annees, new Date().getFullYear()), Math.max(...annees, new Date().getFullYear())] as [number, number],
        };
    }, [donnees]);

    const equipementsPlateformes = useMemo(() => donnees.equipements.filter((e) => idsPlateformes.has(e.plateformeId)), [donnees, idsPlateformes]);
    const equipements = useMemo(() => equipementsPlateformes.filter((e) =>
        correspond(e, DIMENSIONS_EQUIPEMENT, filtres) && dansIntervalle(e.cout, intervalles["e.cout"]) && dansIntervalle(e.annee, intervalles["e.annee"]),
    ), [equipementsPlateformes, filtres, intervalles]);

    const domaineLegende = useMemo(() => domaine(donnees.equipements, valeursLegende, (e) => e.cout ?? 0),
        // eslint-disable-next-line react-hooks/exhaustive-deps
        [donnees, legende]);
    const couleurUnite = ctx.couleurUnite;
    const couleurLegende = useMemo(() => legende === "unite" ? couleurUnite : echelleCouleurs(domaineLegende), [domaineLegende, legende, couleurUnite]);

    // Histogramme : coût par année d'achat, empilé selon la légende choisie
    const histogramme = useMemo(() => {
        const avecAnnee = equipements.filter((e) => e.annee !== null);
        if (!avecAnnee.length) return { categories: [] as string[], series: [] };
        const min = Math.min(...avecAnnee.map((e) => e.annee!));
        const max = Math.max(...avecAnnee.map((e) => e.annee!));
        const categories = Array.from({ length: max - min + 1 }, (_, i) => String(min + i));
        const groupes = new Map<string, number[]>();
        for (const e of avecAnnee) {
            const g = regrouper(valeursLegende(e)[0], domaineLegende);
            if (!groupes.has(g)) groupes.set(g, new Array(categories.length).fill(0));
            groupes.get(g)![e.annee! - min] += e.cout ?? 0;
        }
        const ordre = [...domaineLegende, AUTRES];
        const series = [...groupes.entries()]
            .sort((a, b) => ordre.indexOf(a[0]) - ordre.indexOf(b[0]))
            .map(([libelle, valeurs]) => ({ libelle, valeurs, couleur: couleurLegende(libelle) }));
        return { categories, series };
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [equipements, domaineLegende, couleurLegende]);

    const coutParUnite = useMemo(() => [...agreger(equipements, (e) => [uniteDe(e)], (e) => e.cout ?? 0).entries()]
        .sort((a, b) => b[1] - a[1]).map(([libelle, valeur]) => ({ libelle, valeur, couleur: couleurUnite(libelle) })),
        // eslint-disable-next-line react-hooks/exhaustive-deps
        [equipements, couleurUnite]);

    const domaineAcces = useMemo(() => domaine(donnees.equipements, (e) => [e.modeAcces ?? NON_RENSEIGNE]).sort((a, b) => a === NON_RENSEIGNE ? 1 : b === NON_RENSEIGNE ? -1 : a.localeCompare(b, "fr")), [donnees]);
    const couleurAcces = useMemo(() => echelleCouleurs(domaineAcces), [domaineAcces]);
    const parAcces = useMemo(() => domaineAcces.map((libelle) => ({
        libelle, couleur: couleurAcces(libelle),
        valeur: somme(equipements.filter((e) => (e.modeAcces ?? NON_RENSEIGNE) === libelle), (e) => e.nombre),
    })), [equipements, domaineAcces, couleurAcces]);

    const nombre = somme(equipements, (e) => e.nombre);
    const cout = somme(equipements, (e) => e.cout);
    const champs = (e: TdbEquipement) => [e.nom, e.marque, e.annee, e.cout, e.financeurs.length ? 1 : null];
    const remplissage = equipements.length ? somme(equipements, (e) => champs(e).filter((v) => v !== null && v !== "").length) / (equipements.length * 5) : 0;
    const remplissageAcces = equipements.length ? equipements.filter((e) => e.modeAcces).length / equipements.length : 0;
    const legendeActive = LEGENDES.find((l) => l.valeur === legende)!;

    return (
        <>
            <Paper variant="outlined" sx={{ p: 1.5, display: "flex", gap: 1.5, flexWrap: "wrap", alignItems: "center" }}>
                <Box>
                    <Typography variant="caption" color="text.secondary" component="div">Tranche de coût</Typography>
                    <ToggleButtonGroup size="small" value={filtres["e.tranche"] ?? []} onChange={(_e, v: string[]) => ctx.definir("e.tranche", v)}>
                        {TRANCHES_COUT.map((t) => <ToggleButton key={t} value={t} sx={{ textTransform: "none", py: 0.25 }}>{t}</ToggleButton>)}
                    </ToggleButtonGroup>
                </Box>
                <FiltreIntervalle libelle="Coût d'achat" min={bornes.cout[0]} max={bornes.cout[1]} pas={1000} valeur={intervalles["e.cout"]} onChange={(v) => ctx.definirIntervalle("e.cout", v)} format={formatEuros} />
                <FiltreIntervalle libelle="Année d'achat" min={bornes.annee[0]} max={bornes.annee[1]} valeur={intervalles["e.annee"]} onChange={(v) => ctx.definirIntervalle("e.annee", v)} format={(v) => String(v)} />
                <RangeeFiltres dimensions={DIMENSIONS_EQUIPEMENT.filter((d) => d.cle !== "e.tranche")} lignes={equipementsPlateformes} filtres={filtres} definir={ctx.definir} largeur={190} />
            </Paper>
            <Rangee>
                <Carte valeur={formatNombre(nombre)} libelle="Équipements" />
                <Carte valeur={formatEuros(cout)} libelle="Coût d'achat total" />
                <Carte valeur={nombre ? formatEuros(cout / nombre) : "—"} libelle="Coût moyen par équipement" />
                <Carte valeur={formatPourcent(remplissage)} libelle="Taux de remplissage" aide="Part des champs nom, marque, année, coût et financeur renseignés" />
                <Carte valeur={formatPourcent(remplissageAcces)} libelle="Accès renseigné" aide="Part des équipements dont le mode d'accès est connu (fichier complémentaire)" />
            </Rangee>
            <Panneau
                titre="Coût d'achat par année d'achat / de construction"
                sousTitre="Cliquez sur une couleur pour filtrer"
                actions={<ChoixBoutons libelle="Légende" options={LEGENDES} valeur={legende} onChange={setLegende} />}
                vueTableau={vueSeries(histogramme.categories, histogramme.series, "Année", formatEuros)}
            >
                <BarresEmpilees
                    categories={histogramme.categories}
                    series={histogramme.series}
                    format={formatEuros}
                    hauteur={340}
                    selectionSeries={filtres[legendeActive.cle]}
                    onSerie={(s) => { if (s !== AUTRES) ctx.basculer(legendeActive.cle, s); }}
                />
            </Panneau>
            <Grille colonnes={2}>
                <Panneau titre="Coût d'achat par UMR / UAR" vueTableau={vueParts(coutParUnite, "UMR / UAR", "Coût (€)", formatEuros)}>
                    <Secteurs parts={coutParUnite} format={formatEuros} anneau={false} selection={filtres["p.unite"]} onSelection={(v) => ctx.basculer("p.unite", v)} />
                </Panneau>
                <Panneau titre="Accès à l'équipement" sousTitre="Nombre d'équipements" vueTableau={vueParts(parAcces, "Mode d'accès", "Équipements")}>
                    <Secteurs parts={parAcces} anneau={false} selection={filtres["e.modeAcces"]} onSelection={(v) => ctx.basculer("e.modeAcces", v)} />
                </Panneau>
            </Grille>
            <Panneau titre="Détail des équipements" exportable={false}>
                <TableDonnees lignes={equipements} hauteur={360} total={`Total : ${formatEuros(cout)}`} colonnes={[
                    { cle: "unite", libelle: "UMR / UAR", valeur: (e) => uniteDe(e) },
                    { cle: "plateforme", libelle: "Plateforme", valeur: (e) => plateformesParId.get(e.plateformeId)?.nom ?? null },
                    { cle: "nom", libelle: "Équipement", valeur: (e) => e.nom },
                    { cle: "marque", libelle: "Marque", valeur: (e) => e.marque },
                    { cle: "annee", libelle: "Année", valeur: (e) => e.annee, numerique: true, format: String },
                    { cle: "financeurs", libelle: "Financeurs", valeur: (e) => e.financeurs.join(", ") || null },
                    { cle: "acces", libelle: "Accès", valeur: (e) => e.modeAcces },
                    { cle: "cout", libelle: "Coût d'achat", valeur: (e) => e.cout, numerique: true, format: formatEuros },
                ]} />
            </Panneau>
        </>
    );
}
