import { Alert, Box, CircularProgress, FormControl, InputLabel, MenuItem, Paper, Select, Tab, Tabs, Typography } from "@mui/material";
import { useCallback, useContext, useMemo, useState } from "react";
import { Navigate, useSearchParams } from "react-router-dom";
import { AuthContext } from "../context/authContext";
import { RangeeFiltres, Selections } from "./composants/Filtres";
import { correspond, DIMENSIONS_ENQUETE, DIMENSIONS_EQUIPEMENT, DIMENSIONS_PERSONNEL, DIMENSIONS_PLATEFORME, type Contexte, type Filtres, type Intervalles } from "./modele";
import { useDonneesTableauDeBord } from "./service";
import { echelleCouleurs } from "./palette";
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

export default function TableauxDeBord() {
    const auth = useContext(AuthContext);
    const [params, setParams] = useSearchParams();
    const [annee, setAnnee] = useState<number | null>(null);
    const [filtres, setFiltres] = useState<Filtres>({});
    const [intervalles, setIntervalles] = useState<Intervalles>({});
    const { data, isLoading, isError } = useDonneesTableauDeBord(annee);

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

            {isLoading && <Box sx={{ display: "flex", justifyContent: "center", p: 6 }}><CircularProgress /></Box>}
            {isError && <Alert severity="error">Impossible de charger les données des tableaux de bord.</Alert>}
            {contexte && contexte.donnees.plateformes.length === 0 && (
                <Alert severity="info">Aucune plateforme accessible avec votre compte pour cette année.</Alert>
            )}
            {contexte && contexte.donnees.plateformes.length > 0 && <Page ctx={contexte} />}
        </Box>
    );
}
