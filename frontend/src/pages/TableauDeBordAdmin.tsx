import { Alert, Box, Button, Card, CardActions, CardContent, Chip, List, ListItem, ListItemText, Stack, Typography } from "@mui/material";
import UploadFileIcon from "@mui/icons-material/UploadFile";
import DownloadIcon from "@mui/icons-material/Download";
import DeleteOutlineIcon from "@mui/icons-material/DeleteOutlined";
import FactCheckIcon from "@mui/icons-material/FactCheck";
import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import { useContext, useRef, useState } from "react";
import type { AxiosError } from "axios";
import { SnackbarContext } from "../context/snackbarContext";
import { fetchImports, importerFichier, telechargerModele, viderImport } from "../tableauDeBord/service";
import type { RapportImport, TypeImport } from "../tableauDeBord/types";

const DESCRIPTIONS: Record<TypeImport, { titre: string; texte: string }> = {
    plateformes: {
        titre: "Classement des plateformes",
        texte: "Réseau, observatoire et labellisation de chaque plateforme (identifiée par son nom officiel, son pseudo-ID ou son ID Socle). Plusieurs lignes possibles par plateforme.",
    },
    equipements: {
        titre: "Compléments équipements",
        texte: "Mode d'accès, équipement critique (oui/non), origine (commercial / fait maison) et CPER (oui/non). Identifiez l'équipement par « equipement_id » (colonne #ID_Equipement de l'export Excel Socle) ou par plateforme + nom_equipement.",
    },
    personnels: {
        titre: "Compléments RH (données personnelles)",
        texte: "Genre (F/H) et année de naissance, par adresse e-mail du compte Socle. Ces données ne sont affichées que de façon agrégée, aux administrateurs et à la direction de l'OSU.",
    },
    enquetes: {
        titre: "Enquêtes utilisateurs",
        texte: "Une ligne par réponse et par plateforme utilisée : enquête, id_reponse, laboratoire, équipe, profil, statut, observatoire, plateforme, type_utilisateur (Expert, Fréquent, Régulier, Occasionnel), commentaire.",
    },
};

const TYPES: TypeImport[] = ["plateformes", "equipements", "personnels", "enquetes"];

function CarteImport({ type }: { type: TypeImport }) {
    const snackbar = useContext(SnackbarContext);
    const client = useQueryClient();
    const entree = useRef<HTMLInputElement>(null);
    const [fichier, setFichier] = useState<File | null>(null);
    const [rapport, setRapport] = useState<RapportImport | null>(null);
    const { data } = useQuery({ queryKey: ["tdb-imports"], queryFn: fetchImports });
    const info = data?.imports[type];

    const erreur = (e: unknown) => {
        const message = (e as AxiosError<{ message?: string }>).response?.data?.message ?? "L'opération a échoué.";
        snackbar?.trigger({ message, couleur: "error" });
    };
    const importer = useMutation({
        mutationFn: ({ simulation }: { simulation: boolean }) => importerFichier(type, fichier!, simulation),
        onSuccess: (r) => {
            setRapport(r);
            if (!r.simulation) {
                void client.invalidateQueries({ queryKey: ["tdb-imports"] });
                void client.invalidateQueries({ queryKey: ["tableau-de-bord"] });
                setFichier(null);
                snackbar?.trigger({ message: `${r.lignesImportees} ligne(s) importée(s).`, couleur: "success" });
            }
        },
        onError: erreur,
    });
    const vider = useMutation({
        mutationFn: () => viderImport(type),
        onSuccess: () => {
            setRapport(null);
            void client.invalidateQueries({ queryKey: ["tdb-imports"] });
            void client.invalidateQueries({ queryKey: ["tableau-de-bord"] });
        },
        onError: erreur,
    });

    return (
        <Card variant="outlined">
            <CardContent>
                <Stack direction="row" spacing={1} sx={{ alignItems: "center", mb: 1 }}>
                    <Typography variant="h6" sx={{ flex: 1 }}>{DESCRIPTIONS[type].titre}</Typography>
                    {info
                        ? <Chip size="small" color={info.lignesIgnorees ? "warning" : "success"} label={`${info.lignesImportees} ligne(s) — ${new Date(info.date).toLocaleDateString("fr-FR")}`} />
                        : <Chip size="small" label="Aucune donnée" />}
                </Stack>
                <Typography variant="body2" color="text.secondary">{DESCRIPTIONS[type].texte}</Typography>
                {info?.fichier && <Typography variant="caption" color="text.secondary">Dernier fichier : {info.fichier}</Typography>}
                {rapport && (
                    <Alert severity={rapport.lignesIgnorees ? "warning" : "success"} sx={{ mt: 1.5 }}>
                        {rapport.simulation ? "Vérification : " : "Import : "}
                        {rapport.lignesImportees} ligne(s) valide(s), {rapport.lignesIgnorees} ignorée(s).
                        {rapport.simulation && " Rien n'a été enregistré."}
                        {rapport.erreurs.length > 0 && (
                            <List dense sx={{ maxHeight: 180, overflow: "auto" }}>
                                {rapport.erreurs.map((e, i) => <ListItem key={i} disableGutters><ListItemText primary={`Ligne ${e.ligne} : ${e.message}`} /></ListItem>)}
                            </List>
                        )}
                    </Alert>
                )}
                <input ref={entree} type="file" accept=".csv,.xlsx" hidden onChange={(e) => { setFichier(e.target.files?.[0] ?? null); setRapport(null); e.target.value = ""; }} />
            </CardContent>
            <CardActions sx={{ flexWrap: "wrap", gap: 1 }}>
                <Button size="small" startIcon={<DownloadIcon />} onClick={() => void telechargerModele(type).catch(erreur)}>Modèle CSV</Button>
                <Button size="small" startIcon={<UploadFileIcon />} onClick={() => entree.current?.click()}>
                    {fichier ? fichier.name : "Choisir un fichier"}
                </Button>
                <Button size="small" startIcon={<FactCheckIcon />} disabled={!fichier || importer.isPending} onClick={() => importer.mutate({ simulation: true })}>Vérifier</Button>
                <Button size="small" variant="contained" disabled={!fichier || importer.isPending} onClick={() => importer.mutate({ simulation: false })}>Importer (remplace)</Button>
                <Box sx={{ flex: 1 }} />
                <Button size="small" color="error" startIcon={<DeleteOutlineIcon />} disabled={!info || vider.isPending} onClick={() => vider.mutate()}>Vider</Button>
            </CardActions>
        </Card>
    );
}

export default function TableauDeBordAdmin() {
    return (
        <Box sx={{ p: 2, display: "flex", flexDirection: "column", gap: 2, maxWidth: 1100 }}>
            <Typography variant="h5">Tableaux de bord — données complémentaires</Typography>
            <Alert severity="info">
                Ces fichiers (CSV ou XLSX, 5 Mo max., première ligne = en-têtes) complètent les données saisies dans Socle.
                Chaque import <strong>remplace</strong> toutes les données du même type : utilisez « Vérifier » pour obtenir le rapport sans rien enregistrer.
            </Alert>
            <Box sx={{ display: "grid", gap: 2, gridTemplateColumns: { xs: "1fr", md: "1fr 1fr" } }}>
                {TYPES.map((t) => <CarteImport key={t} type={t} />)}
            </Box>
        </Box>
    );
}
