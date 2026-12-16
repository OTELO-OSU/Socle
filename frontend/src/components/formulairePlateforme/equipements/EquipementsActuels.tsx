import { Box, Button, Chip, Dialog, Divider, Grid, IconButton, Menu, MenuItem, Stack, Typography } from "@mui/material";
import { useContext, useEffect, useState } from "react";
import { FormProvider, useForm, useFormContext, useWatch } from "react-hook-form";
import { RHFTextField } from "../../RHFTextField";
import TreeViewFinance from "../../TreeSelectFinance";
import TroisPoints from "@mui/icons-material/MoreVert";
import { DictionnaireContext } from "../../../context/dictionnaireContext";
import type { Instrument, PlateformeDictionnaire, SourceFinancement } from "../../../services/plateformeService";
import NombreTextField from "../../NombreTextField";
import { Add, Delete } from "@mui/icons-material";
import AcheteurInstrument from "./AcheteurInstrument";
import { formatEmployeurLabel } from "../../../services/formatLabelService";
import AccessibiliteInstrument, { AccessibiliteInstrumentCard } from "./AccessibiliteInstrument";
import OperateurInstrument, { OperateurInstrumentCard } from "./OperateurInstrument";

function InstrumentActuelCard({
    instrument,
    onEdit,
    onDelete,
}: {
    instrument: Instrument;
    onEdit: (instrument: Instrument) => void;
    onDelete: (id: Instrument["id"]) => void;
}) {
    const [anchorEl, setAnchorEl] = useState<null | HTMLElement>(null);
    const open = Boolean(anchorEl);
    const dictionnaireContext = useContext(DictionnaireContext);
    const { watch } = useFormContext();
    const plateformeDictionnaire = watch("dictionnaire") as PlateformeDictionnaire | undefined;


    const displayValue = (value: number | string | null | undefined, suffix = "") => {
        if (value === null || value === undefined || value === "") {
            return "Non renseigné";
        }
        return `${value}${suffix}`;
    };

    return (
        <Box
            sx={{
                border: "1px solid",
                borderColor: "divider",
                borderRadius: 3,
                p: 2.5,
                mb: 2,
                background: "linear-gradient(180deg, #ffffff 0%, #f9fbfd 100%)",
                boxShadow: "0 6px 18px rgba(15, 23, 42, 0.06)",
            }}
        >
            <Box sx={{ display: "flex", justifyContent: "space-between", alignItems: "flex-start", gap: 2 }}>
                <Box sx={{ flex: 1 }}>
                    <Typography variant="h6" sx={{ fontWeight: 700, mb: 1, display: "flex", alignItems: "center", gap: 1 }}>
                        {instrument.nom || "Equipement sans nom"} <Chip label={`Nombre: ${displayValue(instrument.nombre)}`} size="small" color="default" variant="outlined" sx={{ ml: 1 }} />
                    </Typography>

                    <Grid container spacing={1.5} sx={{ mb: 1.5 }}>
                        <Grid size={{ xs: 12, sm: 6 }}>
                            <Typography variant="body2" color="text.secondary">Marque</Typography>
                            <Typography variant="body1">{displayValue(instrument.marque)}</Typography>
                        </Grid>
                        <Grid size={{ xs: 12, sm: 6 }}>
                            <Typography variant="body2" color="text.secondary">Modèle</Typography>
                            <Typography variant="body1">{displayValue(instrument.modele)}</Typography>
                        </Grid>
                        <Grid size={{ xs: 12, sm: 6 }}>
                            <Typography variant="body2" color="text.secondary">Année d'acquisition</Typography>
                            <Typography variant="body1">{displayValue(instrument.annee_acquisition)}</Typography>
                        </Grid>
                        <Grid size={{ xs: 12, sm: 6 }}>
                            <Typography variant="body2" color="text.secondary">Durée d'utilisation</Typography>
                            <Typography variant="body1">{displayValue(instrument.duree_utilisation, " ans")}</Typography>
                        </Grid>
                        <Grid size={{ xs: 12, sm: 6 }}>
                            <Typography variant="body2" color="text.secondary">Coût</Typography>
                            <Typography variant="body1">{displayValue(instrument.cout, " k€")}</Typography>
                        </Grid>
                        <Grid size={{ xs: 12, sm: 6 }}>
                            <Typography variant="body2" color="text.secondary">Valeur de remplacement</Typography>
                            <Typography variant="body1">{displayValue(instrument.valeur_remplacement, " k€")}</Typography>
                        </Grid>
                        <Grid size={{ xs: 12, sm: 6 }}>
                            <Typography variant="body2" color="text.secondary">Acheteur</Typography>
                            <Typography variant="body1">{instrument.acheteur_id == null ? "Non renseigné" : formatEmployeurLabel(
                                plateformeDictionnaire
                                    ? plateformeDictionnaire.employeurs?.[String(instrument.acheteur_id)]
                                    : dictionnaireContext.employeur.find((employeur) => employeur.id === instrument.acheteur_id)
                            ) || "Acheteur inconnu"}</Typography>
                        </Grid>
                        <AccessibiliteInstrumentCard accessibilite={instrument.accessibilite} dictionnaireDistant={plateformeDictionnaire} />
                        <OperateurInstrumentCard operateur={instrument.operateur} dictionnaireDistant={plateformeDictionnaire} />
                    </Grid>

                    <Divider sx={{ my: 1.5 }} />

                    <Typography variant="body2" color="text.secondary" sx={{ mb: 1 }}>
                        Sources de financement
                    </Typography>
                    <Stack direction="row" spacing={1} useFlexGap sx={{ flexWrap: "wrap" }}>
                        {instrument.source_financement.length === 0 && (
                            <Chip label="Aucune source" size="small" variant="outlined" />
                        )}
                        {instrument.source_financement.map((source) => (
                            <Chip
                                key={source.financeur_id}
                                size="small"
                                color="primary"
                                variant="outlined"
                                label={`${plateformeDictionnaire?.entites?.[String(source.financeur_id)]?.nom
                                    ?? dictionnaireContext.sourcesFinancement.find((s) => s.id === source.financeur_id)?.nom
                                    ?? "Financeur inconnu"} • ${source.taux}%`}
                            />
                        ))}
                    </Stack>
                </Box>
                <Box>
                    <IconButton
                        size="small"
                        sx={{
                            border: "1px solid",
                            borderColor: "divider",
                            bgcolor: "background.paper",
                        }}
                        onClick={(e) => setAnchorEl(e.currentTarget)}
                    >
                        <TroisPoints />
                    </IconButton>
                    <Menu open={open} anchorEl={anchorEl} onClose={() => setAnchorEl(null)}>
                        <MenuItem onClick={() => {
                            onEdit(instrument);
                            setAnchorEl(null);
                        }}>
                            Modifier
                        </MenuItem>
                        <MenuItem onClick={() => {
                            onDelete(instrument.id);
                            setAnchorEl(null);
                        }}>Supprimer</MenuItem>
                    </Menu>
                </Box>
            </Box>
        </Box>
    );
}

type DialogInstrumentActuelProps = {
    open: boolean;
    onClose: () => void;
    onSave: (instrument: Instrument) => void;
    instrumentToEdit?: Instrument;
};

function DialogInstrumentActuel({
    open,
    onClose,
    onSave,
    instrumentToEdit,
}: DialogInstrumentActuelProps) {
    const formInstru = useForm<Instrument>({
        shouldUnregister: false,
        defaultValues: {
            nombre: 1,
            source_financement: [],
        },
    });
    const { control, handleSubmit, reset, setValue, getValues, trigger } = formInstru;
    const [step, setStep] = useState(0);

    const cout = useWatch({ control, name: "cout" });
    const sourceFinancement = (useWatch({
        control,
        name: "source_financement",
    }) as SourceFinancement[] | undefined) || [];

    const totalFinancement = sourceFinancement.reduce(
        (sum, source) => sum + (Number(source.taux) || 0),
        0,
    );

    const isTotalFinancementValid =
        Math.abs(totalFinancement - 100) < 0.0001;

    const hasInvalidTaux = sourceFinancement.some(
        (source) => (Number(source.taux) || 0) <= 0,
    );

    const financeurNonRenseigne = sourceFinancement.some(
        (source) => source.financeur_id === null,
    );

    const handleAddSourceFinancement = () => {
        const currentSources = getValues("source_financement") || [];
        setValue(
            "source_financement",
            [...currentSources, { financeur_id: null, taux: 0 }],
            { shouldDirty: true, shouldValidate: true },
        );
    };

    const handleRemoveSourceFinancement = (index: number) => {
        const currentSources = getValues("source_financement") || [];
        setValue(
            "source_financement",
            currentSources.filter((_, sourceIndex) => sourceIndex !== index),
            { shouldDirty: true, shouldValidate: true },
        );
    };

    useEffect(() => {
        if (!open) {
            return;
        }

        if (!instrumentToEdit) {
            reset({
                nom: "",
                nombre: 1,
                marque: "",
                modele: "",
                annee_acquisition: null,
                cout: null,
                valeur_remplacement: null,
                duree_utilisation: null,
                acheteur_id: null,
                accessibilite: null,
                operateur: null,
                source_financement: [],
            });
            return;
        }

        reset({
            nom: instrumentToEdit.nom ?? "",
            nombre: instrumentToEdit.nombre ?? 1,
            marque: instrumentToEdit.marque ?? "",
            modele: instrumentToEdit.modele ?? "",
            annee_acquisition: instrumentToEdit.annee_acquisition ?? null,
            cout: instrumentToEdit.cout ?? null,
            valeur_remplacement: instrumentToEdit.valeur_remplacement ?? null,
            duree_utilisation: instrumentToEdit.duree_utilisation ?? null,
            acheteur_id: instrumentToEdit.acheteur_id ?? null,
            accessibilite: instrumentToEdit.accessibilite ?? null,
            operateur: instrumentToEdit.operateur ?? null,
            source_financement: instrumentToEdit.source_financement.map((source) => ({
                financeur_id: source.financeur_id ?? null,
                taux: source.taux,
            })),
        });
    }, [open, instrumentToEdit, reset]);

    useEffect(() => {
        if (step === 1 && sourceFinancement.length === 0) {
            setValue(
                "source_financement",
                [{ financeur_id: null, taux: 0 }],
                { shouldDirty: true, shouldValidate: true },
            );
        }
    }, [step, sourceFinancement.length, setValue]);

    const onSubmit = (data: Instrument) => {
        const total = (data.source_financement || []).reduce(
            (sum, source) => sum + (Number(source.taux) || 0),
            0,
        );

        const hasInvalidRate = (data.source_financement || []).some(
            (source) => (Number(source.taux) || 0) <= 0,
        );

        if (Math.abs(total - 100) >= 0.0001 || hasInvalidRate) {
            return;
        }

        const hashNouveauInstrument = `actuel-${Date.now()}-${Math.random().toString(36).substring(2)}`;

        const newInstrument: Instrument = {
            id: instrumentToEdit?.id ?? hashNouveauInstrument,
            nom: data.nom ?? null,
            nombre: data.nombre ?? 1,
            marque: data.marque ?? null,
            modele: data.modele ?? null,
            annee_acquisition: data.annee_acquisition ?? null,
            cout: data.cout ?? null,
            valeur_remplacement: data.valeur_remplacement ?? null,
            duree_utilisation: data.duree_utilisation ?? null,
            acheteur_id: data.acheteur_id ?? null,
            accessibilite: data.accessibilite ?? null,
            operateur: data.operateur ?? null,
            source_financement: (data.source_financement || []).map((source) => ({
                financeur_id: source.financeur_id ?? null,
                taux: Number(source.taux),
            })),
            futur: false,
        };
        onSave(newInstrument);
        onClose();
        reset();
        setStep(0);
    };

    const handleNextStep = async () => {
        const isStepOneValid = await trigger(["nom", "nombre"]);

        if (isStepOneValid) {
            setStep(1);
        }
    };

    return (
        <Dialog
            open={open}
            onClose={onClose}
            fullWidth
            maxWidth="md"
            slotProps={{
                paper: {
                    sx: {
                        borderRadius: 3,
                    },
                },
            }}
        >

            <FormProvider {...formInstru}>

                <Box component="form" onSubmit={(e) => {
                    e?.preventDefault()
                    e?.stopPropagation();
                    handleSubmit(onSubmit)();
                }} sx={{ p: 3 }}>
                    <Typography variant="h6" gutterBottom>
                        {instrumentToEdit
                            ? "Modifier un équipement actuel"
                            : "Ajouter un équipement actuel"}
                    </Typography>
                    {step === 0 &&
                        <Box sx={{ border: "1px solid", borderColor: "divider", borderRadius: 2, p: 2 }}>
                            <Typography variant="subtitle1" sx={{ mb: 2, fontWeight: "bold" }}>
                                Général
                            </Typography>
                            <Grid container spacing={2} sx={{ mb: 2 }}>
                                <Grid size={{ xs: 12, sm: 9 }}>
                                    <RHFTextField rules={{ required: "Le champs nom est requis" }} name="nom" control={control} label="Nom de l'équipement" fullWidth />
                                </Grid>
                                <Grid size={{ xs: 12, sm: 3 }}>
                                    <NombreTextField size="medium" name="nombre" control={control} label="Nombre" fullWidth
                                        rules={{ required: "Le nombre est requis", validate: (value) => Number.isInteger(value) || "Le nombre doit être entier" }}
                                        slotProps={{ htmlInput: { inputMode: "numeric", min: 0, step: 1 } }}
                                    />
                                </Grid>
                            </Grid>
                            <Stack direction="row" spacing={2} sx={{ mb: 2 }}>
                                <RHFTextField name="marque" control={control} label="Marque" fullWidth sx={{ mb: 2 }} />
                                <RHFTextField name="modele" control={control} label="Modèle" fullWidth sx={{ mb: 2 }} />
                            </Stack>
                            <AccessibiliteInstrument />
                            <OperateurInstrument />
                            <NombreTextField size="medium" name="annee_acquisition" label="Année d'acquisition" type="number" fullWidth sx={{ mb: 2 }} />
                            <Stack direction="row" spacing={2} sx={{ mb: 2 }}>
                                <NombreTextField
                                    size="medium"
                                    name="cout" label="Coût (k€)" type="number" fullWidth sx={{ mb: 2 }}
                                    helperText={(cout ?? 0) >= 10000
                                        ? <Box component="span" sx={{ color: "warning.main" }}>Attention : le coût est en k€ (1 k€ = 1 000 €), et non en €.</Box>
                                        : undefined} />
                                <NombreTextField
                                    size="medium"
                                    name="valeur_remplacement" label="Valeur de remplacement (k€)" type="number" fullWidth sx={{ mb: 2 }} />
                            </Stack>


                            <NombreTextField name="duree_utilisation"
                                size="medium"
                                label="Durée d'utilisation (ans)" type="number" fullWidth sx={{ mb: 2 }} />
                            <Stack direction="row" spacing={2} sx={{ justifyContent: "end" }}>
                                <Button variant="contained" color="secondary" onClick={onClose}>
                                    Annuler
                                </Button>
                                <Button variant="contained" color="primary" onClick={handleNextStep}>
                                    Suivant
                                </Button>

                            </Stack>
                        </Box>
                    }
                    {step === 1 && <Box sx={{ border: "1px solid", borderColor: "divider", borderRadius: 2, p: 2 }}>
                        <AcheteurInstrument />
                        <Typography variant="subtitle1" sx={{ mb: 1, fontWeight: "bold" }}>
                            Sources de financement
                        </Typography>
                        <Stack direction="row" sx={{ mb: 2, alignItems: "center", justifyContent: "space-between" }}>
                            <Typography variant="body2">Sources de financement de cet équipement</Typography>
                            <IconButton
                                aria-label="Ajouter une source de financement"
                                color="primary"
                                onClick={handleAddSourceFinancement}
                            >
                                <Add />
                            </IconButton>
                        </Stack>
                        {sourceFinancement.map((_, index) => (
                            <Stack
                                key={index}
                                direction={{ xs: "column", sm: "row" }}
                                spacing={1}
                                sx={{ mb: 2, alignItems: { xs: "stretch", sm: "center" } }}
                            >
                                <Box sx={{ flex: "2 1 0", width: { xs: "100%", sm: "auto" }, minWidth: 0 }}>
                                    <TreeViewFinance
                                        selectedId={sourceFinancement[index].financeur_id ?? undefined}
                                        onSelectedIdChange={(id) => {
                                            const currentSources = getValues("source_financement") || [];
                                            const updatedSources = [...currentSources];
                                            updatedSources[index] = {
                                                ...updatedSources[index],
                                                financeur_id: id,
                                            };
                                            setValue("source_financement", updatedSources);
                                        }}
                                    />
                                </Box>
                                <Box sx={{ flex: "1 1 0", width: { xs: "100%", sm: "auto" }, minWidth: 0 }}>
                                    <NombreTextField
                                        size="medium"
                                        name={`source_financement.${index}.taux`}
                                        label="Taux (%)"
                                        type="number"
                                        fullWidth
                                        rules={{
                                            required: "Le taux est requis",
                                            validate: (value) =>
                                                Number(value) > 0 || "Le taux doit etre strictement superieur a 0%",
                                        }}
                                        slotProps={{
                                            htmlInput: {
                                                min: 0.01,
                                                step: 0.01,
                                            },
                                        }}
                                    />
                                </Box>
                                <IconButton
                                    aria-label={`Supprimer la source de financement ${index + 1}`}
                                    color="error"
                                    onClick={() => handleRemoveSourceFinancement(index)}
                                    sx={{ alignSelf: { xs: "flex-end", sm: "center" }, flexShrink: 0 }}
                                >
                                    <Delete />
                                </IconButton>
                            </Stack>
                        ))}

                        <Typography
                            variant="body2"
                            sx={{
                                mt: 1,
                                color: isTotalFinancementValid
                                    ? "success.main"
                                    : "error.main",
                                fontWeight: 600,
                            }}
                        >
                            Total financement: {totalFinancement}%
                            {!isTotalFinancementValid && " (la somme doit etre egale a 100%)"}
                        </Typography>

                        {hasInvalidTaux && (
                            <Typography variant="body2" color="error.main" sx={{ mt: 0.5, fontWeight: 600 }}>
                                Chaque source doit avoir un taux strictement superieur a 0%.
                            </Typography>
                        )}

                        {financeurNonRenseigne && (
                            <Typography variant="body2" color="error.main" sx={{ mt: 0.5, fontWeight: 600 }}>
                                Chaque source doit avoir un financeur renseigné.
                            </Typography>
                        )}

                        <Stack direction="row" spacing={2} sx={{ mt: 2, justifyContent: "end" }}>
                            <Button variant="contained" color="secondary" onClick={() => setStep(0)}>
                                Retour
                            </Button>
                            <Button
                                variant="contained"
                                color="primary"
                                type="submit"
                                disabled={!isTotalFinancementValid || hasInvalidTaux || financeurNonRenseigne}
                            >
                                {instrumentToEdit ? "Enregistrer" : "Ajouter"}
                            </Button>
                        </Stack>
                    </Box>
                    }
                </Box>
            </FormProvider>
        </Dialog >
    )
}

export function EquipementActuels() {
    const { control, getValues, setValue } = useFormContext();
    const [openCreateDialog, setOpenCreateDialog] = useState(false);
    const [instrumentToEdit, setInstrumentToEdit] = useState<Instrument | undefined>(undefined);
    useEffect(() => {
        const instruments = getValues("instruments") as Instrument[] | undefined;
        if (!Array.isArray(instruments)) {
            setValue("instruments", []);
        }
    }, [getValues, setValue]);

    const equipements = (useWatch({
        control,
        name: "instruments",
    }) as Instrument[] | undefined) || [];
    const actuels = equipements?.filter(e => !e.futur) || [];
    return (
        <>
            <Stack direction="row" spacing={2} sx={{ mb: 2, alignItems: "center", justifyContent: "space-between" }}>
                <Typography variant="subtitle1" component="h2" sx={{ fontWeight: "bold", mt: 2 }}>
                    Equipements actuels
                </Typography>
                <Button size="small" variant="contained" color="primary" onClick={() => setOpenCreateDialog(true)}>
                    Ajouter un équipement
                </Button>
            </Stack>

            {openCreateDialog && (
                <DialogInstrumentActuel
                    open
                    onClose={() => setOpenCreateDialog(false)}
                    onSave={(instrument) => {
                        const instruments = getValues("instruments") as Instrument[] | undefined;
                        const newInstruments = [...(instruments || []), instrument];
                        setValue("instruments", newInstruments);
                    }}
                />
            )}

            {instrumentToEdit && (
                <DialogInstrumentActuel
                    open
                    instrumentToEdit={instrumentToEdit}
                    onClose={() => setInstrumentToEdit(undefined)}
                    onSave={(updatedInstrument) => {
                        const instruments = getValues("instruments") as Instrument[] | undefined;
                        const newInstruments = (instruments || []).map((instrument) =>
                            instrument.id === updatedInstrument.id
                                ? updatedInstrument
                                : instrument,
                        );
                        setValue("instruments", newInstruments);
                        setInstrumentToEdit(undefined);
                    }}
                />
            )}

            {actuels.length === 0 && (
                <Typography variant="body1" sx={{ mt: 1 }}>
                    Aucune information sur les équipements actuels de la plateforme.
                </Typography>
            )}
            {actuels.map((instrument) => (
                <InstrumentActuelCard
                    key={instrument.id}
                    instrument={instrument}
                    onEdit={(instrumentToUpdate) => setInstrumentToEdit(instrumentToUpdate)}
                    onDelete={(id) => {
                        const instruments = getValues("instruments") as Instrument[] | undefined;
                        const newInstruments = (instruments || []).filter((inst) => inst.id !== id);
                        setValue("instruments", newInstruments);
                    }}
                />
            ))}
        </>
    )
}