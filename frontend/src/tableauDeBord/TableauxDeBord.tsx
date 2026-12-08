import { Alert, Box, CircularProgress, FormControl, FormControlLabel, InputLabel, LinearProgress, MenuItem, Paper, Select, Switch, Tab, Tabs, Tooltip, Typography } from "@mui/material";
import { useCallback, useContext, useMemo, useState } from "react";
import { Navigate, useSearchParams } from "react-router-dom";
import { AuthContext } from "../context/authContext";
import { RangeeFiltres, Selections } from "./composants/Filtres";
import { correspond, DIMENSIONS_ENQUETE, DIMENSIONS_EQUIPEMENT, DIMENSIONS_PERSONNEL, DIMENSIONS_PLATEFORME, type Contexte, type Filtres, type Intervalles } from "./modele";
import { useDonneesTableauDeBord } from "./service";
import { echelleCouleurs } from "./palette";
import type { TdbDonnees } from "./types";
import { ContexteExport, type InfosExport } from "./exportImage";
import { domaine } from "./modele";
import PageGenerale from "./pages/PageGenerale";
import PageEquipements from "./pages/PageEquipements";
import PageRessourcesHumaines from "./pages/PageRessourcesHumaines";
import PageUtilisation from "./pages/PageUtilisation";
import PageUtilisationRH from "./pages/PageUtilisationRH";
import PageObservatoires from "./pages/PageObservatoires";

const PAGES = [
    { cle: "general", libelle: "Informations générales", composant: PageGenerale },
    { cle: "equipements", libelle: "Équipements", composant: PageEquipements },
    { cle: "rh", libelle: "Ressources humaines", composant: PageRessourcesHumaines },
    { cle: "utilisation", libelle: "Utilisation des plateformes", composant: PageUtilisation },
    { cle: "observatoires", libelle: "Utilisation par observatoire", composant: PageObservatoires },
    { cle: "utilisation-rh", libelle: "Utilisation vs RH", composant: PageUtilisationRH },
];

const LIBELLES: Record<string, string> = Object.fromEntries(
    [...DIMENSIONS_PLATEFORME, ...DIMENSIONS_EQUIPEMENT, ...DIMENSIONS_PERSONNEL, ...DIMENSIONS_ENQUETE].map((d) => [d.cle, d.libelle]).concat([
        ["e.cout", "Coût d'achat (€)"], ["e.annee", "Année d'achat"], ["r.etp", "ETP"], ["r.age", "Âge"],
    ]),
);

/** Deux plateformes de même nom dans des instances différentes : le nom de l'instance est ajouté pour les distinguer. */
function distinguerHomonymes(donnees: TdbDonnees): TdbDonnees {
    const instancesParNom = new Map<string, Set<string>>();
    for (const p of donnees.plateformes) {
        if (!instancesParNom.has(p.nom)) instancesParNom.set(p.nom, new Set());
        instancesParNom.get(p.nom)!.add(p.instance ?? "");
    }
    if (![...instancesParNom.values()].some((s) => s.size > 1)) return donnees;
    return {
        ...donnees,
        plateformes: donnees.plateformes.map((p) => (instancesParNom.get(p.nom)!.size > 1 && p.instance ? { ...p, nom: `${p.nom} (${p.instance})` } : p)),
    };
}

/** Avertit quand des instances moissonnées manquent : les totaux et les filtres sont alors incomplets. */
function AlerteMoissonnage({ donnees }: { donnees: TdbDonnees }) {
    const instances = donnees.meta.moissonnage?.instances ?? [];
    const indisponibles = instances.filter((i) => i.statut === "indisponible").map((i) => i.host);
    const anciennes = instances.filter((i) => i.statut === "ancienne").map((i) => i.host);
    if (!indisponibles.length && !anciennes.length) return null;
    return (
        <Alert severity="warning">
            Résultats incomplets : les plateformes de {[...indisponibles, ...anciennes].join(", ")} ne sont pas comptées.
            {indisponibles.length > 0 && <> {indisponibles.length > 1 ? "Ces instances n'ont pas répondu" : "Cette instance n'a pas répondu"} (nouvel essai au prochain chargement).</>}
            {anciennes.length > 0 && <> {anciennes.join(", ")} {anciennes.length > 1 ? "utilisent" : "utilise"} une version de Socle sans tableaux de bord partagés : à mettre à jour.</>}
        </Alert>
    );
}

export default function TableauxDeBord() {
    const auth = useContext(AuthContext);
    const [params, setParams] = useSearchParams();
    const [annee, setAnnee] = useState<number | null>(null);
    const [filtres, setFiltres] = useState<Filtres>({});
    const [intervalles, setIntervalles] = useState<Intervalles>({});
    const [moissonnees, setMoissonnees] = useState(true);
    const { data: brutes, isLoading, isError, isFetching } = useDonneesTableauDeBord(annee, moissonnees);
    const data = useMemo(() => (brutes ? distinguerHomonymes(brutes) : undefined), [brutes]);
    const instances = data?.meta.moissonnage?.instances ?? [];

    const page = PAGES.find((p) => p.cle === params.get("page")) ?? PAGES[0];

    const definir = useCallback((cle: string, valeurs: string[]) => setFiltres((f) => ({ ...f, [cle]: valeurs })), []);
    const basculer = useCallback((cle: string, valeur: string) => setFiltres((f) => {
        const actuelles = f[cle] ?? [];
        return { ...f, [cle]: actuelles.includes(valeur) ? actuelles.filter((v) => v !== valeur) : [...actuelles, valeur] };
    }), []);
    const definirIntervalle = useCallback((cle: string, v: [number, number] | null) => setIntervalles((i) => {
        const copie = { ...i };
        if (v) copie[cle] = v; else delete copie[cle];
        return copie;
    }), []);

    const couleurUnite = useMemo(() => {
        if (!data) return echelleCouleurs([]);
        const unites = domaine(data.plateformes, (p) => [p.unite]);
        const labos = domaine(data.enquetes, (s) => (s.laboratoire ? [s.laboratoire] : [])).filter((l) => !unites.includes(l));
        return echelleCouleurs([...unites, ...labos]);
    }, [data]);

    const contexte: Contexte | null = useMemo(() => {
        if (!data) return null;
        const plateformes = data.plateformes.filter((p) => correspond(p, DIMENSIONS_PLATEFORME, filtres));
        return {
            donnees: data,
            plateformesParId: new Map(data.plateformes.map((p) => [p.id, p])),
            plateformes,
            idsPlateformes: new Set(plateformes.map((p) => p.id)),
            filtres,
            intervalles,
            couleurUnite,
            basculer,
            definir,
            definirIntervalle,
        };
    }, [data, filtres, intervalles, couleurUnite, basculer, definir, definirIntervalle]);

    const infosExport: InfosExport = useMemo(() => ({
        page: page.libelle,
        annee,
        selections: [
            ...Object.entries(filtres).filter(([, v]) => v.length).map(([cle, v]) => `${LIBELLES[cle] ?? cle} = ${v.join(", ")}`),
            ...Object.entries(intervalles).map(([cle, [a, b]]) => `${LIBELLES[cle] ?? cle} entre ${a.toLocaleString("fr-FR")} et ${b.toLocaleString("fr-FR")}`),
            ...(instances.length > 0 && !moissonnees ? ["sans les plateformes moissonnées"] : []),
        ].join(" ; "),
    }), [page.libelle, annee, filtres, intervalles, instances.length, moissonnees]);

    if (auth && !auth.isAuthLoading && !auth.estConnecte) return <Navigate to="/connexion" replace />;

    const derniereMaj = data ? Object.values(data.meta.imports).map((i) => i.date).sort().pop() : undefined;
    const Page = page.composant;

    return (
        <Box sx={{ p: { xs: 1, md: 2 }, display: "flex", flexDirection: "column", gap: 1.5, background: "linear-gradient(180deg, #f8fafc 0%, #eef2ff 100%)", minHeight: "100%" }}>
            <Paper variant="outlined" sx={{ p: 1.5, display: "flex", flexDirection: "column", gap: 1.25 }}>
                <Box sx={{ display: "flex", alignItems: "center", gap: 2, flexWrap: "wrap" }}>
                    <Typography variant="h5" component="h1" sx={{ fontWeight: 600, flex: 1 }}>Tableaux de bord</Typography>
                    {derniereMaj && (
                        <Typography variant="caption" color="text.secondary">
                            Données complémentaires importées le {new Date(derniereMaj).toLocaleDateString("fr-FR")}
                        </Typography>
                    )}
                    {instances.length > 0 && (
                        <Tooltip title={`Plateformes des autres instances Socle : ${instances.map((i) => i.host).join(", ")}`}>
                            <FormControlLabel
                                control={<Switch size="small" checked={moissonnees} onChange={(e) => {
                                    setMoissonnees(e.target.checked);
                                    // un filtre sur une instance moissonnée viderait tous les visuels
                                    if (!e.target.checked) definir("p.instance", []);
                                }} />}
                                label={<Typography variant="body2">Plateformes moissonnées</Typography>}
                            />
                        </Tooltip>
                    )}
                    <FormControl size="small" sx={{ minWidth: 160 }}>
                        <InputLabel id="tdb-annee">Année de saisie</InputLabel>
                        <Select labelId="tdb-annee" label="Année de saisie" value={annee ?? ""} onChange={(e) => { const v = String(e.target.value); setAnnee(v === "" ? null : Number(v)); }}>
                            <MenuItem value="">Dernière disponible</MenuItem>
                            {data?.meta.annees.map((a) => <MenuItem key={a} value={a}>{a}</MenuItem>)}
                        </Select>
                    </FormControl>
                </Box>
                {data && (
                    <Box sx={{ display: "flex", gap: 1, flexWrap: "wrap" }}>
                        <RangeeFiltres dimensions={DIMENSIONS_PLATEFORME} lignes={data.plateformes} filtres={filtres} definir={definir} largeur={200} />
                    </Box>
                )}
                <Selections filtres={filtres} intervalles={intervalles} libelles={LIBELLES} definir={definir} definirIntervalle={definirIntervalle}
                    effacer={() => { setFiltres({}); setIntervalles({}); }} />
            </Paper>

            <Tabs value={page.cle} onChange={(_e, v) => setParams({ page: v })} variant="scrollable" scrollButtons="auto">
                {PAGES.map((p) => <Tab key={p.cle} value={p.cle} label={p.libelle} sx={{ textTransform: "none" }} />)}
            </Tabs>

            {isFetching && !isLoading && <LinearProgress aria-label="Actualisation des données" />}
            {data && <AlerteMoissonnage donnees={data} />}
            {isLoading && (
                <Box sx={{ display: "flex", flexDirection: "column", alignItems: "center", gap: 1, p: 6 }}>
                    <CircularProgress />
                    {moissonnees && <Typography variant="caption" color="text.secondary">Interrogation des instances moissonnées…</Typography>}
                </Box>
            )}
            {isError && <Alert severity="error">Impossible de charger les données des tableaux de bord.</Alert>}
            {contexte && contexte.donnees.plateformes.length === 0 && (
                <Alert severity="info">Aucune plateforme accessible avec votre compte pour cette année.</Alert>
            )}
            {contexte && contexte.donnees.plateformes.length > 0 && (
                <ContexteExport.Provider value={infosExport}>
                    <Page ctx={contexte} />
                </ContexteExport.Provider>
            )}
        </Box>
    );
}
