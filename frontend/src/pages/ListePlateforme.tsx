import { useContext, useEffect, useMemo, useState } from "react";
import { fetchPlateformeListeParPage, type PlateformeLight } from "../services/plateformeService";
import { Alert, Autocomplete, Box, Button, Card, CardActions, CardContent, Checkbox, Container, Divider, FormControlLabel, FormGroup, LinearProgress, Link, List, MenuItem, Pagination, Paper, Stack, TextField, Typography } from "@mui/material";
import { Link as LinkRouter } from "react-router-dom";
import { ArrowDownward, ArrowUpward, BarChart, Description, Done, Download, Group, Key, Launch, Save, Verified } from "@mui/icons-material";
import { downloadAllPlateformes, downloadPlateformesByTag, downloadPlateformesByUnite, downloadSinglePlateforme } from "../services/exportService";
import { formatUniteLabel } from "../services/formatLabelService";
import { AuthContext } from "../context/authContext";
import { DictionnaireContext } from "../context/dictionnaireContext";
import type { SelectOption } from "../provider/DictionnaireProvider";

type UniteExportOption = SelectOption & { host?: string };

function IconeTitre({ brouillon }: { brouillon: boolean }) {
    if (brouillon) {
        return <Save />
    } else {
        return <Done />
    }
}

function afficherDate(date: string | null | undefined) {
    if (date == null) return "Non disponible";
    const valeur = new Date(date);
    return Number.isNaN(valeur.getTime()) ? "Date invalide" : valeur.toLocaleString("fr-FR", {
        dateStyle: "short",
        timeStyle: "short",
    });
}

function PlateformeCard({ plateforme, harvester, host }: { plateforme: PlateformeLight; harvester: boolean; host?: string }) {
    const personnel = plateforme.dernier_historique.personnels

    const responsableScientifique = personnel.filter(p => p.responsable_scientifique);
    const responsableTechnique = personnel.filter(p => p.responsable_technique);

    return (
        <>
            <Card key={plateforme.id}>
                <CardContent>
                    <Box sx={{ display: 'flex', justifyContent: 'space-between' }}>
                        <Box>
                            <Box component={LinkRouter} to={`/plateforme/edition?id=${plateforme.id}&harvester=${harvester}&host=${host}`}>
                                {harvester && <Typography variant="caption">Moissonnée : {host}</Typography>}
                                {plateforme.pseudoId && (
                                    <Typography variant="subtitle1" color="primary" sx={{ display: 'flex', mb: 1, alignItems: 'center', gap: 0.5, fontWeight: 'bold' }}>{plateforme.pseudoId}</Typography>
                                )}
                                <Typography variant="h6" sx={{ display: 'flex', alignItems: 'center', gap: 0.5, fontWeight: 'bold' }}><IconeTitre brouillon={plateforme.dernier_historique.brouillon} />{plateforme.dernier_historique.nom_officiel}</Typography>
                                {plateforme.instrument_national && (
                                    <Typography variant="subtitle1" color="textPrimary" sx={{ display: "flex", alignItems: "center", gap: 0.5, mt: 1, fontWeight: "bold" }}>
                                        <Verified fontSize="small" />
                                        Instrument national
                                    </Typography>
                                )}
                            </Box>
                            {plateforme.dernier_historique.description && (
                                <Box sx={{ mt: 2 }}>
                                    <Typography variant="body1" color="textPrimary" sx={{ display: 'flex', alignItems: 'center', gap: 0.5, fontWeight: "medium" }}>
                                        <Description />
                                        Description :
                                    </Typography>
                                    <Typography
                                        variant="body2" color="textPrimary" sx={{ px: 4 }}
                                    >
                                        {plateforme.dernier_historique.description.length > 200 ? plateforme.dernier_historique.description.substring(0, 500) + "..." : plateforme.dernier_historique.description}
                                    </Typography>
                                </Box>
                            )}
                            {responsableScientifique.length > 0 && (
                                <>
                                    <Box sx={{ mt: 2 }}>
                                        <Typography variant="body1" color="textPrimary" sx={{ display: 'flex', alignItems: 'center', gap: 0.5, fontWeight: "medium" }}>
                                            <Group />
                                            Responsable Scientifique :
                                        </Typography>
                                        <List sx={{ px: 4 }}>
                                            {responsableScientifique.map((personnel) => (
                                                <Typography key={personnel.utilisateur_id} variant="body2" color="textPrimary">
                                                    {personnel.utilisateur.prenom} {personnel.utilisateur.nom} | {personnel.utilisateur.email}
                                                </Typography>
                                            ))}
                                        </List>
                                    </Box>
                                </>)}
                            {responsableTechnique.length > 0 && (
                                <>
                                    <Box sx={{ mt: 2 }}>
                                        <Typography variant="body1" color="textPrimary" sx={{ display: 'flex', alignItems: 'center', gap: 0.5, fontWeight: "medium" }}>
                                            <Group />
                                            Responsable Technique :
                                        </Typography>
                                        <List sx={{ px: 4 }}>
                                            {responsableTechnique.map((personnel) => (
                                                <Typography key={personnel.utilisateur_id} variant="body2" color="textPrimary">
                                                    {personnel.utilisateur.prenom} {personnel.utilisateur.nom} | {personnel.utilisateur.email}
                                                </Typography>
                                            ))}
                                        </List>
                                    </Box>
                                </>)}
                            {plateforme.ayant_acces && plateforme.ayant_acces.length > 0 && (
                                <>
                                    <Box sx={{ mt: 2 }}>
                                        <Typography variant="body1" color="textPrimary" sx={{ display: 'flex', alignItems: 'center', gap: 0.5, fontWeight: "medium" }}>
                                            <Key />
                                            Personnes ayant accès à la plateforme :
                                        </Typography>
                                        <List sx={{ px: 4 }}>
                                            {plateforme.ayant_acces.map((user) => (
                                                <Typography key={user.id} variant="body2" color="textPrimary">
                                                    {user.prenom} {user.nom} | {user.email}
                                                </Typography>
                                            ))}
                                        </List>
                                    </Box>
                                </>)}
                            <Box sx={{ mt: 2 }}>
                                <Typography variant="body1" color="textPrimary" sx={{ display: 'flex', alignItems: 'center', gap: 0.5, fontWeight: "medium" }}>
                                    <BarChart />
                                    Taux de remplissage : {plateforme.pourcentage_remplissage ?? 0}%
                                </Typography>
                                <LinearProgress variant="determinate" value={plateforme.pourcentage_remplissage ?? 0} sx={{ height: 10, width: "100%", maxWidth: "500px", mt: 2, borderRadius: 5 }} />
                            </Box>
                        </Box>
                        {plateforme.dernier_historique.logo_url &&
                            <Box>
                                <img src={plateforme.dernier_historique.logo_url} alt={`${plateforme.dernier_historique.nom_officiel} logo`} style={{ maxHeight: 126 }} />
                            </Box>
                        }
                    </Box>
                </CardContent>
                <Box component="footer">
                    <Box sx={{ px: 2, color: "text.secondary" }}>
                        <Typography variant="body2">
                            Dernier enregistrement : {afficherDate(plateforme.date_dernier_enregistrement)}
                        </Typography>
                        <Typography variant="body2">
                            Dernière validation : {afficherDate(plateforme.date_derniere_validation)}
                        </Typography>
                    </Box>
                    <CardActions>
                        <Button nativeButton={false} component={LinkRouter} to={`/plateforme/edition?id=${plateforme.id}&harvester=${harvester}&host=${host}`} color="primary" sx={{ cursor: 'pointer' }}>
                            <Launch fontSize="small" sx={{ mr: 0.5 }} />
                            Voir les détails
                        </Button>
                        <Button nativeButton={false} component={Link} onClick={() => downloadSinglePlateforme({ plateformeId: plateforme.id, harvester: harvester, host: host! })} color="primary" sx={{ cursor: 'pointer' }}>
                            <Download fontSize="small" sx={{ mr: 0.5 }} />
                            Exporter
                        </Button>
                    </CardActions>
                </Box>
            </Card >
        </>
    )
}

export function ListePlateforme() {
    const [plateformes, setPlateformes] = useState<PlateformeLight[]>([]);
    const [tagsExportIds, setTagsExportIds] = useState<number[]>([]);
    const [unitesExportIds, setUnitesExportIds] = useState<number[]>([]);
    const [unitesDistantesExport, setUnitesDistantesExport] = useState<UniteExportOption[]>([]);
    const [recherche, setRecherche] = useState('');
    const [critereTri, setCritereTri] = useState<'habituel' | 'validation' | 'modification'>('habituel');
    const [ordreTri, setOrdreTri] = useState<'asc' | 'desc'>('desc');
    const tri = critereTri === 'habituel' ? critereTri : `${critereTri}_${ordreTri}`;
    const [tagsSelectionnes, setTagsSelectionnes] = useState<number[]>([]);
    const [tagsDispo, setTagsDispo] = useState<{ id: number; nom: string, nombre_plateformes: number }[]>([]);
    const [tagsDisponibles, setTagsDisponibles] = useState<boolean | null>(null);
    const largeurCompteur = Math.max(1, ...tagsDispo.map(tag => String(tag.nombre_plateformes).length));
    const [page, setPage] = useState(1);
    const [totalPages, setTotalPages] = useState(1);
    const [isLoading, setIsLoading] = useState(false);
    const [erreurChargement, setErreurChargement] = useState<string | null>(null);
    const [instancesIndisponibles, setInstancesIndisponibles] = useState<string[]>([]);
    const [instancesUnitesIndisponibles, setInstancesUnitesIndisponibles] = useState<string[]>([]);
    const [instancesUnitesAnciennes, setInstancesUnitesAnciennes] = useState<string[]>([]);
    const [exportTagId, setExportTagId] = useState('');
    const [exportLaboId, setExportLaboId] = useState('');
    const [exportHost, setExportHost] = useState<string | undefined>(undefined);
    const [exportEnCours, setExportEnCours] = useState(false);
    const [exportErreur, setExportErreur] = useState<string | null>(null);

    const lancerExport = async (action: () => Promise<void>) => {
        setExportEnCours(true);
        setExportErreur(null);
        try {
            await action();
        } catch (error) {
            console.error("Erreur lors de l'export :", error);
            setExportErreur("L'export a échoué (droits insuffisants ou instance indisponible).");
        } finally {
            setExportEnCours(false);
        }
    };

    const tagIdValide = /^[1-9]\d*$/.test(exportTagId.trim());
    const laboIdValide = /^[1-9]\d*$/.test(exportLaboId.trim());

    const authContext = useContext(AuthContext);
    const dictionnaireContext = useContext(DictionnaireContext);

    const tagsExport = useMemo(() => tagsExportIds.includes(-1)
        ? dictionnaireContext.tagsOptions
        : dictionnaireContext.tagsOptions.filter(tag => tagsExportIds.includes(Number(tag.value))),
    [dictionnaireContext.tagsOptions, tagsExportIds]);
    const uniteExport = useMemo<UniteExportOption[]>(() => {
        const unitesLocales = unitesExportIds.includes(-1)
            ? dictionnaireContext.uniteOptions
            : dictionnaireContext.uniteOptions.filter(unite => unitesExportIds.includes(Number(unite.value)));
        return [...unitesLocales, ...unitesDistantesExport];
    }, [dictionnaireContext.uniteOptions, unitesExportIds, unitesDistantesExport]);

    useEffect(() => {
        let actif = true;
        const fetchPlateformes = async () => {
            setIsLoading(true);
            setErreurChargement(null);
            try {
                const { plateformes, pages_total, tags_export, unites_export, unites_distantes_export, instances_unites_indisponibles, instances_unites_anciennes, filtres, instances_indisponibles, tags_disponibles } = await fetchPlateformeListeParPage(page, recherche, tagsSelectionnes.length ? tagsSelectionnes : null, tri);
                if (!actif) return;
                const pagesDisponibles = Math.max(1, pages_total);
                if (page > pagesDisponibles) {
                    setPage(pagesDisponibles);
                    return;
                }
                setPlateformes(plateformes);
                setTagsDispo(filtres);
                setTagsDisponibles(tags_disponibles);
                setTotalPages(pagesDisponibles);
                setInstancesIndisponibles(instances_indisponibles);
                setInstancesUnitesIndisponibles(instances_unites_indisponibles ?? []);
                setInstancesUnitesAnciennes(instances_unites_anciennes ?? []);
                setTagsExportIds(tags_export);
                setUnitesExportIds(unites_export);
                setUnitesDistantesExport((unites_distantes_export ?? []).map(unite => ({
                    value: unite.id,
                    label: `${formatUniteLabel(unite)} (${unite.host})`,
                    host: unite.host,
                })));
            } catch (error) {
                if (!actif) return;
                console.error("Erreur lors du chargement des plateformes :", error);
                setErreurChargement("Impossible de charger les plateformes locales et moissonnées.");
            } finally {
                if (actif) setIsLoading(false);
            }
        };
        fetchPlateformes();
        return () => { actif = false; };
    }, [page, recherche, tagsSelectionnes, tri]);

    return (
        <Container sx={{ py: 4 }}>
            <Typography variant="h5" component={"h1"}>Liste des plateformes</Typography>
            {(authContext?.estAdmin || authContext?.estDu || tagsExport.length > 0) && (
                <Stack direction="row" sx={{ my: 2, alignItems: "center", flexWrap: "wrap", gap: 2 }}>
                    {authContext?.estAdmin && (
                        <Button variant="contained" startIcon={<Download />} disabled={exportEnCours} onClick={() => lancerExport(downloadAllPlateformes)}>
                            Tout exporter
                        </Button>
                    )}
                    {tagsExport.length > 0 && (
                        <Stack direction={{ xs: "column", sm: "row" }} spacing={2} sx={{ flex: "1 1 400px", minWidth: 0, maxWidth: "100%", alignItems: { sm: "center" } }}>
                            <Autocomplete
                                options={tagsExport}
                                size="small"
                                onChange={(_event, newValue) => setExportTagId(newValue?.value.toString() || '')}
                                sx={{ flex: 1, minWidth: 0, width: { xs: "100%", sm: "auto" } }}
                                renderInput={(params) => <TextField {...params} label="Tag" />}
                            />
                            <Button variant="outlined" startIcon={<Download />} disabled={exportEnCours || !tagIdValide} onClick={() => lancerExport(() => downloadPlateformesByTag(Number(exportTagId)))}>
                                Exporter par tag
                            </Button>
                        </Stack>
                    )}
                    {(authContext?.estAdmin || authContext?.estDu) && (
                        <Stack direction={{ xs: "column", sm: "row" }} spacing={2} sx={{ flex: "1 1 400px", minWidth: 0, maxWidth: "100%", alignItems: { sm: "center" } }}>
                            <Autocomplete
                                options={uniteExport}
                                size="small"
                                getOptionKey={(option) => `${option.host ?? 'local'}-${option.value}`}
                                isOptionEqualToValue={(option, value) => option.value === value.value && option.host === value.host}
                                onChange={(_event, newValue) => {
                                    setExportLaboId(newValue?.value.toString() || '');
                                    setExportHost(newValue?.host);
                                }}
                                sx={{ flex: 1, minWidth: 0, width: { xs: "100%", sm: "auto" } }}
                                renderInput={(params) => <TextField {...params} label="Unité" />}
                            />
                            <Button variant="outlined" startIcon={<Download />} disabled={exportEnCours || !laboIdValide} onClick={() => lancerExport(() => downloadPlateformesByUnite(exportLaboId ? Number(exportLaboId) : 0, exportHost))}>
                                Exporter par unité
                            </Button>
                        </Stack>
                    )}
                </Stack>
            )}
            {exportEnCours && <LinearProgress sx={{ mb: 2 }} />}
            {exportErreur && <Typography color="error" sx={{ mb: 2 }}>{exportErreur}</Typography>}
            {!isLoading && !erreurChargement && instancesUnitesIndisponibles.length > 0 && (
                <Alert severity="warning" sx={{ mb: 2 }}>
                    Impossible de charger les unités exportables des instances suivantes : {instancesUnitesIndisponibles.join(', ')}.
                </Alert>
            )}
            {!isLoading && !erreurChargement && instancesUnitesAnciennes.length > 0 && (
                <Alert severity="warning" sx={{ mb: 2 }}>
                    Les instances suivantes doivent être mises à jour pour afficher les unités sans plateforme : {instancesUnitesAnciennes.join(', ')}.
                </Alert>
            )}
            {!isLoading && !erreurChargement && instancesIndisponibles.length > 0 && (
                <Alert severity="warning" sx={{ mb: 2 }}>
                    La liste est incomplète : impossible de charger les plateformes des instances suivantes : {instancesIndisponibles.join(', ')}.
                    Les totaux et les filtres ne tiennent pas compte de ces plateformes.
                </Alert>
            )}
            <Box sx={{ display: "flex", flexDirection: { xs: "column", md: "row" }, gap: 3, alignItems: "flex-start" }}>
                <Paper component="aside" variant="outlined" sx={{ p: 2, width: { xs: "100%", md: 320 }, flexShrink: 0, boxSizing: "border-box" }}>
                    <Typography component="h2" variant="h6">Filtrer par tag</Typography>
                    <Typography variant="body2" color="text.secondary">Au moins un des tags sélectionnés</Typography>
                    <FormGroup sx={{ gap: 1 }}>
                        {tagsDispo.map(tag => (
                            <FormControlLabel
                                key={tag.id}
                                control={<Checkbox
                                    checked={tagsSelectionnes.includes(tag.id)}
                                    onChange={(_, checked) => {
                                        setTagsSelectionnes(current => checked ? [...current, tag.id] : current.filter(id => id !== tag.id));
                                        setPage(1);
                                    }}
                                />}
                                label={<Box sx={{ display: "flex", alignItems: "center", justifyContent: "space-between", gap: 1, width: "100%", minWidth: 0 }}>
                                    <Box component="span" title={tag.nom} sx={{ bgcolor: "primary.main", color: "primary.contrastText", px: 1, py: 0.5, borderRadius: 1, fontSize: "0.875rem", flex: 1, minWidth: 0, overflow: "hidden", display: "-webkit-box", WebkitBoxOrient: "vertical", WebkitLineClamp: 2 }}>{tag.nom}</Box>
                                    <Box component="span" sx={{ width: `${largeurCompteur}ch`, flexShrink: 0, textAlign: "right", fontVariantNumeric: "tabular-nums" }}>{tag.nombre_plateformes}</Box>
                                </Box>}
                                sx={{ mr: 0, ".MuiFormControlLabel-label": { flex: 1, minWidth: 0 } }}
                            />
                        ))}
                    </FormGroup>
                    {tagsDisponibles === false && <Alert severity="warning">Impossible de charger les filtres : le service de tags est indisponible.</Alert>}
                    {tagsDisponibles === true && tagsDispo.length === 0 && <Typography variant="body2">Aucun tag disponible.</Typography>}
                    {tagsSelectionnes.length > 0 && (
                        <Button onClick={() => { setTagsSelectionnes([]); setPage(1); }}>
                            Effacer les filtres
                        </Button>
                    )}
                </Paper>
                <Box sx={{ flex: 1, minWidth: 0, width: "100%" }}>
                    <Stack direction="row" divider={<Divider orientation="vertical" flexItem />} spacing={2} sx={{ my: 2, alignItems: "center", flexWrap: "nowrap" }}>
                        <TextField
                            type="text"
                            placeholder="Rechercher une plateforme..."
                            helperText="Recherchez aussi par responsable scientifique ou technique."
                            value={recherche}
                            onChange={(e) => { setRecherche(e.target.value); setPage(1); }}
                            sx={{ flex: 1, minWidth: 0 }}
                        />
                        <Pagination
                            count={totalPages}
                            page={page}
                            onChange={(_, newPage) => setPage(newPage)}
                            sx={{ flexShrink: 0 }}
                        />
                    </Stack>
                    <Stack direction={{ xs: "column", sm: "row" }} spacing={1} sx={{ mb: 1, alignItems: { sm: "center" } }}>
                        <TextField
                            select
                            size="small"
                            label="Trier par"
                            value={critereTri}
                            onChange={(e) => {
                                const valeur = e.target.value;
                                if (valeur === 'habituel' || valeur === 'validation' || valeur === 'modification') {
                                    setCritereTri(valeur);
                                    setPage(1);
                                }
                            }}
                            sx={{ minWidth: { sm: 260 } }}
                        >
                            <MenuItem value="habituel">Ordre alphabétique</MenuItem>
                            <MenuItem value="validation">Dernière validation</MenuItem>
                            <MenuItem value="modification">Dernier enregistrement</MenuItem>
                        </TextField>
                        {critereTri !== 'habituel' && (
                            <Button
                                variant="outlined"
                                startIcon={ordreTri === 'desc' ? <ArrowDownward /> : <ArrowUpward />}
                                onClick={() => {
                                    setOrdreTri(ordre => ordre === 'desc' ? 'asc' : 'desc');
                                    setPage(1);
                                }}
                            >
                                {ordreTri === 'desc' ? "Plus récentes d'abord" : "Plus anciennes d'abord"}
                            </Button>
                        )}
                    </Stack>
                    {critereTri !== 'habituel' && (
                        <Typography variant="caption" color="text.secondary" sx={{ display: "block", mb: 2 }}>
                            Les dates indisponibles sont considérées comme les plus anciennes.
                        </Typography>
                    )}

                    {isLoading ? (
                        <Typography component={'p'} variant="h6">Chargement...</Typography>
                    ) : erreurChargement ? (
                        <Typography color="error" role="alert">{erreurChargement}</Typography>
                    ) : (
                        <Box sx={{ display: 'flex', flexDirection: 'column', gap: 2 }}>
                            {plateformes.map((plateforme) => (
                                <PlateformeCard key={`${plateforme.instance_host ?? 'local'}/${plateforme.id}`} harvester={!!plateforme.instance_host} host={plateforme.instance_host} plateforme={plateforme} />
                            ))}
                            {plateformes.length === 0 && (
                                <Typography variant="body1" sx={{ mb: 2 }}>
                                    Aucune plateforme trouvée.
                                </Typography>
                            )}
                        </Box>
                    )}
                    <Button onClick={() => setPage((prev) => Math.max(prev - 1, 1))} disabled={page === 1}>
                        Précédent
                    </Button>
                    <Typography variant="body2" component={'span'}> Page {page} sur {totalPages} </Typography>
                    <Button onClick={() => setPage((prev) => Math.min(prev + 1, totalPages))} disabled={page === totalPages}>
                        Suivant
                    </Button>
                </Box>
            </Box>
        </Container>
    );
}