import { Alert, AlertTitle, Box, Button, Card, CardActions, CardContent, Checkbox, Chip, Dialog, DialogActions, DialogContent, DialogTitle, FormControlLabel, IconButton, Link, Stack, TextField, Typography } from "@mui/material";
import Account from '@mui/icons-material/AccountCircle';
import ManageAccounts from "@mui/icons-material/ManageAccounts";
import WarningIcon from '@mui/icons-material/Warning';
import { FormProvider, useForm, useFormContext, useWatch } from "react-hook-form";
import { useContext, useEffect, useState } from "react";
import { AgentAutocompleteField } from "../../AgentAutocompleteField";
import { modifierAgent, type Agent, soumettreAgentAuDu } from "../../../services/agentService";
import { typePersonnelLabel, canClassifyPersonnel } from "../../../services/formatLabelService";
import { AgentAdvancedFields } from "../../AgentAdvancedFields";
import { SnackbarContext } from "../../../context/snackbarContext";
import NombreTextFieldHint from "../../NombreTextFieldHint";
import { DictionnaireContext } from "../../../context/dictionnaireContext";
import { Delete, Edit } from "@mui/icons-material";
import type { PlateformeDictionnaire } from "../../../services/plateformeService";
import type { AxiosError } from "axios";
import type { ApiError } from "../../../utils/axios";
import { datesContratPourEnregistrement, getErreurDatesContrat } from "../../../services/agentFormLogicService";

type PersonnelActuelFormValue = {
    utilisateur_id: number;
    utilisateur: Agent;
    quotite: number | null;
    responsable_scientifique: boolean;
    responsable_technique: boolean;
    responsable_plateforme: boolean;
};

const PERSONNELS_FIELD_NAME = "personnels";
const COULEUR_RESPONSABLE_SCIENTIFIQUE = "#ede7f6";
const COULEUR_RESPONSABLE_TECHNIQUE = "#e8f5e9";

function getMissingMandatoryFields(agent: Agent, isCDD: boolean): string[] {
    const missingFields: string[] = [];

    if (!agent.nom?.trim()) missingFields.push("Nom");
    if (!agent.prenom?.trim()) missingFields.push("Prénom");
    if (!agent.email?.trim()) missingFields.push("Email");
    if (agent.employeur_id === null || agent.employeur_id === undefined) missingFields.push("Employeur");
    if (agent.unite_id === null || agent.unite_id === undefined) missingFields.push("Unité");
    if (agent.type_contrat_id === null || agent.type_contrat_id === undefined) {
        missingFields.push("Type de contrat");
    } else if (isCDD) {
        if (agent.doctorant !== true && agent.doctorant !== false) {
            missingFields.push("Doctorant");
        } else if (agent.doctorant) {
            if (agent.universite_rattachement_id === null || agent.universite_rattachement_id === undefined) {
                missingFields.push("Université de rattachement");
            }
        } else {
            if (agent.corps_id === null || agent.corps_id === undefined) missingFields.push("Corps");
            if (agent.grade_id === null || agent.grade_id === undefined) missingFields.push("Grade");
        }
    } else {
        if (agent.corps_id === null || agent.corps_id === undefined) missingFields.push("Corps");
        if (agent.grade_id === null || agent.grade_id === undefined) missingFields.push("Grade");
    }

    return missingFields;
}

type DialogAjoutPersonnelProps = {
    onAdd: (personnel: PersonnelActuelFormValue) => void;
};

function DialogAjoutPersonnel({ onAdd }: DialogAjoutPersonnelProps) {
    const [open, setOpen] = useState(false);
    const [agent, setAgent] = useState<Agent | null>(null);
    const [quotite, setQuotite] = useState<number | null>(null);
    const [errorMessage, setErrorMessage] = useState<string | null>(null);

    const handleAgentChange = (value: Agent | null) => {
        setAgent(value);
        setErrorMessage(null);
    };

    const handleClickOpen = () => {
        setOpen(true);
    };

    const handleClose = () => {
        setOpen(false);
        setAgent(null);
        setQuotite(null);
        setErrorMessage(null);
    };

    const handleAdd = () => {
        if (!agent) {
            setErrorMessage("Veuillez sélectionner un agent.");
            return;
        }

        let quotiteNumber = null;
        if (!agent.doctorant) {
            if (quotite === null || quotite === undefined) {
                setErrorMessage("Veuillez saisir la quotité de travail.");
                return;
            }
            quotiteNumber = Number(quotite);

            const isQuotiteInvalid = quotiteNumber < 0 || quotiteNumber > 100;

            if (isQuotiteInvalid) {
                setErrorMessage("La quotité doit être un nombre entre 0 et 100.");
                return;
            }
        }

        onAdd({
            utilisateur_id: agent.id!,
            utilisateur: {
                id: agent.id,
                nom: agent.nom,
                prenom: agent.prenom,
                email: agent.email,
                employeur_id: agent.employeur_id ?? null,
                corps_id: agent.corps_id ?? null,
                grade_id: agent.grade_id ?? null,
                type_contrat_id: agent.type_contrat_id ?? null,
                date_debut_contrat: agent.date_debut_contrat ?? null,
                date_fin_contrat: agent.date_fin_contrat ?? null,
                unite_id: agent.unite_id ?? null,
                doctorant: agent.doctorant ?? null,
                universite_rattachement_id: agent.universite_rattachement_id ?? null,
                baps_ids: agent.baps_ids ?? [],
                emploi_types_ids: agent.emploi_types_ids ?? [],
                section_cnrs_id: agent.section_cnrs_id ?? null,
                cnu_id: agent.cnu_id ?? null,
            },
            quotite: quotiteNumber,
            responsable_scientifique: false,
            responsable_technique: false,
            responsable_plateforme: false,
        });

        handleClose();
    };

    return (
        <>
            <Button variant="contained" color="primary" size="small" onClick={handleClickOpen}>
                Modifier les personnels actuels
            </Button>
            <Dialog open={open} onClose={handleClose}>
                <Box sx={{ p: 2, display: "flex", flexDirection: "column", gap: 2 }}>
                    <Typography variant="h6" component="h2">
                        Modifier les personnels actuels
                    </Typography>
                    <AgentAutocompleteField label="Agent" value={agent} onChange={handleAgentChange} />
                    {agent && !agent.doctorant && (
                        <TextField
                            label="Quotité de travail (%)"
                            placeholder="50"
                            type="number"
                            value={quotite}
                            onChange={(event) => {
                                setQuotite(event.target.value ? Number(event.target.value) : null);
                                setErrorMessage(null);
                            }}
                            slotProps={{ htmlInput: { min: 0, max: 100 } }}
                        />
                    )}
                    {errorMessage && (
                        <Typography color="error" variant="body2">
                            {errorMessage}
                        </Typography>
                    )}
                    <DialogSoumettreAuDu onUtilisateurCree={setAgent} />
                    <Box sx={{ display: "flex", justifyContent: "end", gap: 1 }}>
                        <Button onClick={handleClose} color="primary">
                            Annuler
                        </Button>
                        <Button onClick={handleAdd} variant="contained" color="primary">
                            Ajouter
                        </Button>
                    </Box>
                </Box>
            </Dialog>
        </>
    )
}

function DialogSoumettreAuDu({ onUtilisateurCree }: { onUtilisateurCree: (agent: Agent) => void }) {
    const [open, setOpen] = useState(false);
    const localForm = useForm<{
        nom: string;
        prenom: string;
        email: string;
        employeur: number | null;
        corps: number | null;
        grade: number | null;
        type_contrat: number | null;
        unite: number | null;
        doctorant: boolean | null;
        universite_rattachement: number | null;
        baps_ids: number[];
        emploi_types_ids: number[];
        section_cnrs: number | null;
        cnu: number | null;
    }>({
        defaultValues: {
            nom: "",
            prenom: "",
            email: "",
            employeur: null,
            corps: null,
            grade: null,
            type_contrat: null,
            unite: null,
            doctorant: null,
            universite_rattachement: null,
            baps_ids: [],
            emploi_types_ids: [],
            section_cnrs: null,
            cnu: null,
        },
    });

    const { handleSubmit, control, reset } = localForm;

    const snackbar = useContext(SnackbarContext);

    const onSubmit = async (data: {
        nom: string;
        prenom: string;
        email: string;
        employeur: number | null;
        corps: number | null;
        grade: number | null;
        type_contrat: number | null;
        unite: number | null;
        doctorant: boolean | null;
        universite_rattachement: number | null;
        baps_ids: number[];
        emploi_types_ids: number[];
        section_cnrs: number | null;
        cnu: number | null;
    }) => {
        if (!data.nom.trim() || !data.prenom.trim()) {
            snackbar?.trigger({
                couleur: "error",
                message: "Le nom et le prénom sont requis",
            });
            return;
        }

        if (!/^\S+@\S+$/i.test(data.email)) {
            snackbar?.trigger({
                couleur: "error",
                message: "L'email n'est pas valide",
            });
            return;
        }

        try {
            const res = await soumettreAgentAuDu({
                nom: data.nom,
                prenom: data.prenom,
                email: data.email,
                employeur_id: data.employeur,
                corps_id: data.corps,
                grade_id: data.grade,
                type_contrat_id: data.type_contrat,
                unite_id: data.unite,
                doctorant: data.doctorant,
                universite_rattachement_id: data.universite_rattachement,
                section_cnrs_id: data.section_cnrs,
                cnu_id: data.cnu,
                baps_ids: data.baps_ids,
                emploi_types_ids: data.emploi_types_ids,
            });

            onUtilisateurCree({
                id: res.utilisateur.id,
                nom: res.utilisateur.nom,
                prenom: res.utilisateur.prenom,
                email: res.utilisateur.email,
                employeur_id: res.utilisateur.employeur_id ?? null,
                corps_id: res.utilisateur.corps_id ?? null,
                grade_id: res.utilisateur.grade_id ?? null,
                type_contrat_id: res.utilisateur.type_contrat_id ?? null,
                unite_id: res.utilisateur.unite_id ?? null,
                doctorant: res.utilisateur.doctorant,
                universite_rattachement_id: res.utilisateur.universite_rattachement_id ?? null,
                section_cnrs_id: res.utilisateur.section_cnrs_id ?? null,
                cnu_id: res.utilisateur.cnu_id ?? null,
                baps_ids: res.utilisateur.baps_ids,
                emploi_types_ids: res.utilisateur.emploi_types_ids,
            });


            reset();
            setOpen(false);
            snackbar?.trigger({
                couleur: "success",
                message: res.message,
            })
        }
        catch (error) {
            const axiosError = error as { response?: { data?: { message?: string } } };
            const message = axiosError.response?.data?.message ?? "Une erreur est survenue lors de la création de l'agent. Veuillez réessayer.";
            snackbar?.trigger({
                couleur: "error",
                message: message,
            })
        }
    };

    const onError = (errors: unknown) => {
        console.log(errors);
    };

    const handleClickOpen = () => {
        setOpen(true);
    };

    const handleClose = () => {
        setOpen(false);
    };

    const employeur_id = useWatch({ control, name: "employeur" }) ?? null;
    const unite_id = useWatch({ control, name: "unite" }) ?? null;
    const type_contrat_id = useWatch({ control, name: "type_contrat" }) ?? null;
    const nom = useWatch({ control, name: "nom" }) ?? "";
    const prenom = useWatch({ control, name: "prenom" }) ?? "";
    const email = useWatch({ control, name: "email" }) ?? "";
    const doctorant = useWatch({ control, name: "doctorant" }) ?? null;
    const universite_rattachement_id = useWatch({ control, name: "universite_rattachement" }) ?? null;
    const corps_id = useWatch({ control, name: "corps" }) ?? null;
    const grade_id = useWatch({ control, name: "grade" }) ?? null;
    const baps_ids = useWatch({ control, name: "baps_ids" }) ?? [];
    const emploi_types_ids = useWatch({ control, name: "emploi_types_ids" }) ?? [];
    const section_cnrs_id = useWatch({ control, name: "section_cnrs" }) ?? null;
    const cnu_id = useWatch({ control, name: "cnu" }) ?? null;


    return (
        <>
            <FormProvider {...localForm}>
                <Link
                    onClick={(event) => {
                        event.preventDefault();
                        handleClickOpen();
                    }}
                    variant="body2"
                    href="#"
                    underline="hover"
                >
                    L'agent
                    n'existe pas ? Cliquez ici pour le créer.
                </Link>
                <Dialog open={open} onClose={handleClose}>
                    <Box component={"form"} onSubmit={(e) => {
                        e.preventDefault();
                        e.stopPropagation();
                        handleSubmit(onSubmit, onError)(e);
                    }} sx={{ p: 2, display: "flex", flexDirection: "column", gap: 2 }}>
                        <Typography variant="h6" component="h2">
                            Soumettre une création d'agent au DU
                        </Typography>
                        <AgentAdvancedFields
                            value={{
                                nom,
                                prenom,
                                email,
                                employeur_id,
                                unite_id,
                                type_contrat_id,
                                doctorant,
                                universite_rattachement_id,
                                corps_id,
                                grade_id,
                                baps_ids,
                                emploi_types_ids,
                                section_cnrs_id,
                                cnu_id,
                            }}
                            onChange={(next) => {
                                localForm.setValue("nom", next.nom, { shouldDirty: true });
                                localForm.setValue("prenom", next.prenom, { shouldDirty: true });
                                localForm.setValue("email", next.email, { shouldDirty: true });
                                localForm.setValue("employeur", next.employeur_id!, { shouldDirty: true });
                                localForm.setValue("unite", next.unite_id!, { shouldDirty: true });
                                localForm.setValue("type_contrat", next.type_contrat_id!, { shouldDirty: true });
                                localForm.setValue("doctorant", next.doctorant!, { shouldDirty: true });
                                localForm.setValue("universite_rattachement", next.universite_rattachement_id!, { shouldDirty: true });
                                localForm.setValue("corps", next.corps_id!, { shouldDirty: true });
                                localForm.setValue("grade", next.grade_id!, { shouldDirty: true });
                                localForm.setValue("baps_ids", next.baps_ids!, { shouldDirty: true });
                                localForm.setValue("emploi_types_ids", next.emploi_types_ids!, { shouldDirty: true });
                                localForm.setValue("section_cnrs", next.section_cnrs_id!, { shouldDirty: true });
                                localForm.setValue("cnu", next.cnu_id!, { shouldDirty: true });
                            }}
                        />


                        <Button type="submit" variant="contained" color="primary">
                            Soumettre l'agent au DU
                        </Button>
                    </Box>
                </Dialog>
            </FormProvider>
        </>
    )
}

type PersonnelCardProps = {
    personnel: PersonnelActuelFormValue;
    onDelete: () => void;
    onQuotaUpdate: (number: number | null) => void;
    onAgentUpdate: (agent: Agent) => void;
    onResponsibilitiesUpdate: (responsable_scientifique: boolean, responsable_technique: boolean) => void;
};

function PersonnelCard({ personnel, onDelete, onQuotaUpdate, onAgentUpdate, onResponsibilitiesUpdate, disabled }: PersonnelCardProps & { disabled: boolean }) {
    const estResponsableScientifique = personnel.responsable_scientifique;
    const estResponsableTechnique = personnel.responsable_technique;
    const estResponsablePlateforme = personnel.responsable_plateforme;
    const backgroundGradient = estResponsableScientifique
        ? `linear-gradient(90deg, ${COULEUR_RESPONSABLE_SCIENTIFIQUE} 0%, #ffffff 70%)`
        : estResponsableTechnique
            ? `linear-gradient(90deg, ${COULEUR_RESPONSABLE_TECHNIQUE} 0%, #ffffff 70%)`
            : "background.paper";

    const dictionnaireContext = useContext(DictionnaireContext);
    const { watch } = useFormContext();
    const plateformeDictionnaire = watch("dictionnaire") as PlateformeDictionnaire | undefined;
    const corps = plateformeDictionnaire?.corps?.[String(personnel.utilisateur.corps_id)]
        ?? dictionnaireContext?.corps.find(c => c.id === personnel.utilisateur.corps_id)
        ?? null;
    const typeContrat = plateformeDictionnaire?.types_contrat?.[String(personnel.utilisateur.type_contrat_id)]
        ?? dictionnaireContext?.typeContrat.find(t => t.id === personnel.utilisateur.type_contrat_id)
        ?? null;
    const missingMandatoryFields = getMissingMandatoryFields(personnel.utilisateur, typeContrat?.nom === "CDD");
    const classificationImpossible = !canClassifyPersonnel(corps?.acronyme, typeContrat?.nom, personnel.utilisateur.doctorant);

    const [dialogOpen, setDialogOpen] = useState(false);
    const [newQuotite, setNewQuotite] = useState<number | null>(personnel.quotite);
    const [agentDialogOpen, setAgentDialogOpen] = useState(false);
    const [editableAgent, setEditableAgent] = useState<Agent | null>(null);
    const [isSavingAgent, setIsSavingAgent] = useState(false);
    const [responsabilitiesDialogOpen, setResponsabilitiesDialogOpen] = useState(false);
    const [responsableScientifiqueLocal, setResponsableScientifiqueLocal] = useState(estResponsableScientifique);
    const [responsableTechniqueLocal, setResponsableTechniqueLocal] = useState(estResponsableTechnique);
    const snackbar = useContext(SnackbarContext);

    const handleOpenAgentDialog = () => {
        setEditableAgent({ ...personnel.utilisateur, id: personnel.utilisateur_id });
        setAgentDialogOpen(true);
    };

    const handleCloseAgentDialog = () => {
        if (isSavingAgent) {
            return;
        }
        setAgentDialogOpen(false);
        setEditableAgent(null);
    };

    const handleSaveAgent = async () => {
        if (!editableAgent) {
            return;
        }

        setIsSavingAgent(true);
        try {
            const result = await modifierAgent(personnel.utilisateur_id, {
                nom: editableAgent.nom,
                prenom: editableAgent.prenom,
                email: editableAgent.email,
                employeur_id: editableAgent.employeur_id ?? null,
                corps_id: editableAgent.corps_id ?? null,
                grade_id: editableAgent.grade_id ?? null,
                type_contrat_id: editableAgent.type_contrat_id ?? null,
                ...datesContratPourEnregistrement(editableAgent, dictionnaireContext.typeContrat),
                unite_id: editableAgent.unite_id ?? null,
                doctorant: editableAgent.doctorant ?? false,
                universite_rattachement_id: editableAgent.universite_rattachement_id ?? null,
                baps_ids: editableAgent.baps_ids ?? [],
                emploi_types_ids: editableAgent.emploi_types_ids ?? [],
                section_cnrs_id: editableAgent.section_cnrs_id ?? null,
                cnu_id: editableAgent.cnu_id ?? null,
            });

            onAgentUpdate(result.utilisateur);
            setAgentDialogOpen(false);
            setEditableAgent(null);
            snackbar?.trigger({
                message: "Informations de l'agent mises à jour",
                couleur: "success",
            });
        } catch (error) {
            const errorAxios = error as AxiosError<ApiError>;
            snackbar?.trigger({
                message: errorAxios.response?.data.message ?? "Erreur lors de la mise à jour des informations de l'agent",
                couleur: "error",
            });
        } finally {
            setIsSavingAgent(false);
        }
    };

    const handleOpenResponsabilitiesDialog = () => {
        setResponsableScientifiqueLocal(estResponsableScientifique);
        setResponsableTechniqueLocal(estResponsableTechnique);
        setResponsabilitiesDialogOpen(true);
    };

    const handleCloseResponsabilitiesDialog = () => {
        setResponsabilitiesDialogOpen(false);
    };

    const handleSaveResponsibilities = () => {
        onResponsibilitiesUpdate(responsableScientifiqueLocal, responsableTechniqueLocal);
        setResponsabilitiesDialogOpen(false);
    };

    return (
        <Box sx={{
            p: 2, py: 1, my: 1, border: "1px solid", borderColor: "divider", borderRadius: 2, display: "flex", flexWrap: "wrap", alignItems: "center", justifyContent: "space-between", gap: 1,
            background: backgroundGradient,
        }}>

            <Dialog open={dialogOpen} onClose={() => setDialogOpen(false)}>
                <Card>
                    <CardContent>
                        <Typography variant="h6" component="h2">
                            Changement de la quotité de travail
                        </Typography>
                        <TextField
                            sx={{ mt: 2 }}
                            fullWidth
                            label="Quotité de travail (%)"
                            placeholder="50"
                            type="number"
                            value={newQuotite ?? 0}
                            onChange={(event) => {
                                setNewQuotite(event.target.value ? Number(event.target.value) : null);
                            }}
                            slotProps={{ htmlInput: { min: 0, max: 100 } }}
                        />
                        <Button
                            sx={{ mt: 2 }}
                            startIcon={<ManageAccounts />}
                            onClick={handleOpenAgentDialog}
                            disabled={disabled}
                        >
                            Modifier les informations de l'agent
                        </Button>
                    </CardContent>
                    <CardActions sx={{ display: "flex", justifyContent: "end" }}>
                        <Button onClick={() => setDialogOpen(false)} color="primary">
                            Annuler
                        </Button>
                        <Button onClick={() => {
                            onQuotaUpdate(newQuotite);
                            setDialogOpen(false)
                        }} variant="contained" color="primary">
                            Valider
                        </Button>
                    </CardActions>
                </Card>
                <Dialog open={agentDialogOpen} onClose={handleCloseAgentDialog} fullWidth maxWidth="md">
                    <DialogTitle>Modifier les informations de l'agent</DialogTitle>
                    <DialogContent>
                        {editableAgent && (
                            <Stack spacing={2} sx={{ pt: 1 }}>
                                <AgentAdvancedFields
                                    value={editableAgent}
                                    onChange={(next) => setEditableAgent(next)}
                                    disabled={isSavingAgent}
                                    afficherDatesContrat
                                />
                            </Stack>
                        )}
                    </DialogContent>
                    <DialogActions>
                        <Button color="inherit" onClick={handleCloseAgentDialog} disabled={isSavingAgent}>
                            Annuler
                        </Button>
                        <Button variant="contained" onClick={handleSaveAgent} disabled={isSavingAgent || !editableAgent || !!getErreurDatesContrat(editableAgent, dictionnaireContext.typeContrat)}>
                            Enregistrer
                        </Button>
                    </DialogActions>
                </Dialog>
            </Dialog>

            <Dialog open={responsabilitiesDialogOpen} onClose={handleCloseResponsabilitiesDialog} fullWidth maxWidth="sm">
                <DialogTitle>Définir les responsabilités</DialogTitle>
                <DialogContent>
                    <Stack spacing={2} sx={{ pt: 2 }}>
                        <FormControlLabel
                            control={
                                <Checkbox
                                    checked={responsableScientifiqueLocal}
                                    onChange={(event) => setResponsableScientifiqueLocal(event.target.checked)}
                                />
                            }
                            label="Responsable scientifique"
                        />
                        <FormControlLabel
                            control={
                                <Checkbox
                                    checked={responsableTechniqueLocal}
                                    onChange={(event) => setResponsableTechniqueLocal(event.target.checked)}
                                />
                            }
                            label="Responsable technique"
                        />
                    </Stack>
                </DialogContent>
                <DialogActions>
                    <Button color="inherit" onClick={handleCloseResponsabilitiesDialog}>
                        Annuler
                    </Button>
                    <Button variant="contained" onClick={handleSaveResponsibilities}>
                        Enregistrer
                    </Button>
                </DialogActions>
            </Dialog>


            <Box sx={{
                display: "flex", flexWrap: "wrap", alignItems: "center", gap: 1, minWidth: 0, overflowWrap: "anywhere",
            }}>
                <Account />
                <Typography variant="body2" sx={{ fontWeight: 600 }}>
                    {personnel.utilisateur.nom} {personnel.utilisateur.prenom}
                </Typography>
                <Typography variant="body2" color="text.secondary">{personnel.utilisateur.email}</Typography>
                {
                    personnel.quotite !== null && <Chip label={`${personnel.quotite}%`} size="small" />
                }
                {estResponsableScientifique && <Chip sx={{ bgcolor: COULEUR_RESPONSABLE_SCIENTIFIQUE }} label="Responsable scientifique" size="small" />}
                {estResponsableTechnique && <Chip sx={{ bgcolor: COULEUR_RESPONSABLE_TECHNIQUE }} label="Responsable technique" size="small" />}
            </Box >
            {missingMandatoryFields.length > 0 && (
                <Alert severity="warning" sx={{ flexBasis: "100%", order: 1, py: 0.25 }}>
                    <AlertTitle sx={{ mb: 0, fontWeight: 800 }}>Informations obligatoires manquantes</AlertTitle>
                    À compléter : {missingMandatoryFields.join(", ")}.
                </Alert>
            )}
            {classificationImpossible && missingMandatoryFields.length === 0 && (
                <Alert
                    severity="error"
                    variant="filled"
                    icon={<WarningIcon />}
                    sx={{ flexBasis: "100%", order: 1, py: 0.25, fontWeight: 700 }}
                >
                    <AlertTitle sx={{ mb: 0, fontWeight: 800 }}>Classification impossible</AlertTitle>
                    Renseignez le type de contrat et le corps de cet agent pour permettre sa classification.
                </Alert>
            )}
            <Box>
                <IconButton color="primary" disabled={disabled} aria-label="Modifier la quotité" onClick={() => {
                    setNewQuotite(personnel.quotite);
                    setDialogOpen(true);
                }}>
                    <Edit />
                </IconButton>
                <IconButton color="primary" disabled={disabled} aria-label="Modifier les responsabilités" onClick={handleOpenResponsabilitiesDialog} title="Modifier les responsabilités">
                    <ManageAccounts />
                </IconButton>
                <IconButton color="primary" disabled={estResponsableScientifique || estResponsableTechnique || estResponsablePlateforme} onClick={onDelete}>
                    <Delete />
                </IconButton>
            </Box>

        </Box >
    )

}

export function PersonnelActuels({ disabled = false }: { disabled?: boolean }) {
    const { getValues, setValue, watch } = useFormContext();

    // Remplissage initial
    useEffect(() => {
        const initialValue = getValues(PERSONNELS_FIELD_NAME) as PersonnelActuelFormValue[] | undefined;
        if (!Array.isArray(initialValue)) {
            setValue(PERSONNELS_FIELD_NAME, [], { shouldDirty: false, shouldValidate: false });
        }
    }, [getValues, setValue]);

    // On attache un watcher sur les personnels pour forcer le re-render du composant à chaque modification de la liste des personnels
    const personnels = (watch(PERSONNELS_FIELD_NAME) as PersonnelActuelFormValue[] | undefined) ?? [];

    const handleAddPersonnel = (personnel: PersonnelActuelFormValue) => {
        // Ici personnel et le nouvel agent
        const currentPersonnels = (getValues(PERSONNELS_FIELD_NAME) as PersonnelActuelFormValue[] | undefined) ?? [];
        const existingPersonnelIndex = currentPersonnels.findIndex((current) => current.utilisateur_id === personnel.utilisateur_id);

        // On modifie la personne si elle existe déjà
        if (existingPersonnelIndex >= 0) {
            const updated = [...currentPersonnels];
            const persMerge = { ...personnel, responsable_plateforme: currentPersonnels[existingPersonnelIndex].responsable_plateforme, responsable_scientifique: currentPersonnels[existingPersonnelIndex].responsable_scientifique, responsable_technique: currentPersonnels[existingPersonnelIndex].responsable_technique };
            updated[existingPersonnelIndex] = persMerge;
            setValue(PERSONNELS_FIELD_NAME, updated, { shouldDirty: true, shouldTouch: true, shouldValidate: true });
            return;
        } else {
            // On modifie la valeur pour y mettre un tableau naissant de la destructuration de l'ancien tableau + le nouveau personnel
            setValue(PERSONNELS_FIELD_NAME, [...currentPersonnels, personnel], {
                shouldDirty: true,
                shouldTouch: true,
                shouldValidate: true,
            });
        }
    };

    const handleDeletePersonnel = (utilisateur_id: number) => {
        const currentPersonnels = (getValues(PERSONNELS_FIELD_NAME) as PersonnelActuelFormValue[] | undefined) ?? [];
        const nextPersonnels = currentPersonnels.filter((personnel) => personnel.utilisateur_id !== utilisateur_id);

        setValue(PERSONNELS_FIELD_NAME, nextPersonnels, {
            shouldDirty: true,
            shouldTouch: true,
            shouldValidate: true,
        });
    };

    const handleUpdateQuotite = (utilisateur_id: number, newQuotite: number | null) => {
        const currentPersonnels = (getValues(PERSONNELS_FIELD_NAME) as PersonnelActuelFormValue[] | undefined) ?? [];
        const updatedPersonnels = currentPersonnels.map((personnel) => {
            if (personnel.utilisateur_id === utilisateur_id) {
                return { ...personnel, quotite: newQuotite };
            }
            return personnel;
        });

        setValue(PERSONNELS_FIELD_NAME, updatedPersonnels, {
            shouldDirty: true,
            shouldTouch: true,
            shouldValidate: true,
        });
    };

    const handleUpdateAgent = (utilisateur_id: number, agent: Agent) => {
        const currentPersonnels = (getValues(PERSONNELS_FIELD_NAME) as PersonnelActuelFormValue[] | undefined) ?? [];
        const updatedPersonnels = currentPersonnels.map((personnel) =>
            personnel.utilisateur_id === utilisateur_id
                ? { ...personnel, utilisateur: agent }
                : personnel
        );

        setValue(PERSONNELS_FIELD_NAME, updatedPersonnels, {
            shouldDirty: true,
            shouldTouch: true,
            shouldValidate: true,
        });
    };

    const handleUpdateResponsibilities = (
        utilisateur_id: number,
        responsable_scientifique: boolean,
        responsable_technique: boolean
    ) => {
        const currentPersonnels = (getValues(PERSONNELS_FIELD_NAME) as PersonnelActuelFormValue[] | undefined) ?? [];
        const updatedPersonnels = currentPersonnels.map((personnel) =>
            personnel.utilisateur_id === utilisateur_id
                ? {
                    ...personnel,
                    responsable_scientifique,
                    responsable_technique,
                }
                : personnel
        );

        setValue(PERSONNELS_FIELD_NAME, updatedPersonnels, {
            shouldDirty: true,
            shouldTouch: true,
            shouldValidate: true,
        });
    };

    const dictionnaireContext = useContext(DictionnaireContext);
    const plateformeDictionnaire = watch("dictionnaire") as PlateformeDictionnaire | undefined;

    const personnelsItStatutaire = personnels.filter((personnel) => {
        const corps = plateformeDictionnaire?.corps?.[String(personnel.utilisateur.corps_id)]
            ?? dictionnaireContext?.corps.find(c => c.id === personnel.utilisateur.corps_id)
            ?? null;
        const typeContrat = plateformeDictionnaire?.types_contrat?.[String(personnel.utilisateur.type_contrat_id)]
            ?? dictionnaireContext?.typeContrat.find(t => t.id === personnel.utilisateur.type_contrat_id)
            ?? null;
        return typePersonnelLabel(corps?.acronyme, typeContrat?.nom, personnel.utilisateur.doctorant) == "IT Statutaire";
    });

    const personnelsItCDD = personnels.filter((personnel) => {
        const corps = plateformeDictionnaire?.corps?.[String(personnel.utilisateur.corps_id)]
            ?? dictionnaireContext?.corps.find(c => c.id === personnel.utilisateur.corps_id)
            ?? null;
        const typeContrat = plateformeDictionnaire?.types_contrat?.[String(personnel.utilisateur.type_contrat_id)]
            ?? dictionnaireContext?.typeContrat.find(t => t.id === personnel.utilisateur.type_contrat_id)
            ?? null;
        return typePersonnelLabel(corps?.acronyme, typeContrat?.nom, personnel.utilisateur.doctorant) == "IT CDD";
    });

    const personnelsItCDI = personnels.filter((personnel) => {
        const corps = plateformeDictionnaire?.corps?.[String(personnel.utilisateur.corps_id)]
            ?? dictionnaireContext?.corps.find(c => c.id === personnel.utilisateur.corps_id)
            ?? null;
        const typeContrat = plateformeDictionnaire?.types_contrat?.[String(personnel.utilisateur.type_contrat_id)]
            ?? dictionnaireContext?.typeContrat.find(t => t.id === personnel.utilisateur.type_contrat_id)
            ?? null;
        return typePersonnelLabel(corps?.acronyme, typeContrat?.nom, personnel.utilisateur.doctorant) == "IT CDI";
    });

    const personnelsChercheursStatutaires = personnels.filter((personnel) => {
        const corps = plateformeDictionnaire?.corps?.[String(personnel.utilisateur.corps_id)]
            ?? dictionnaireContext?.corps.find(c => c.id === personnel.utilisateur.corps_id)
            ?? null;
        const typeContrat = plateformeDictionnaire?.types_contrat?.[String(personnel.utilisateur.type_contrat_id)]
            ?? dictionnaireContext?.typeContrat.find(t => t.id === personnel.utilisateur.type_contrat_id)
            ?? null;
        return typePersonnelLabel(corps?.acronyme, typeContrat?.nom, personnel.utilisateur.doctorant) == "Chercheur Statutaire";
    });

    const personnelsChercheursCDD = personnels.filter((personnel) => {
        const corps = plateformeDictionnaire?.corps?.[String(personnel.utilisateur.corps_id)]
            ?? dictionnaireContext?.corps.find(c => c.id === personnel.utilisateur.corps_id)
            ?? null;
        const typeContrat = plateformeDictionnaire?.types_contrat?.[String(personnel.utilisateur.type_contrat_id)]
            ?? dictionnaireContext?.typeContrat.find(t => t.id === personnel.utilisateur.type_contrat_id)
            ?? null;
        return typePersonnelLabel(corps?.acronyme, typeContrat?.nom, personnel.utilisateur.doctorant) == "Chercheur CDD";
    });

    const personnelsChercheursCDI = personnels.filter((personnel) => {
        const corps = plateformeDictionnaire?.corps?.[String(personnel.utilisateur.corps_id)]
            ?? dictionnaireContext?.corps.find(c => c.id === personnel.utilisateur.corps_id)
            ?? null;
        const typeContrat = plateformeDictionnaire?.types_contrat?.[String(personnel.utilisateur.type_contrat_id)]
            ?? dictionnaireContext?.typeContrat.find(t => t.id === personnel.utilisateur.type_contrat_id)
            ?? null;
        return typePersonnelLabel(corps?.acronyme, typeContrat?.nom, personnel.utilisateur.doctorant) == "Chercheur CDI";
    });

    const doctorants = personnels.filter((personnel) => {
        const corps = plateformeDictionnaire?.corps?.[String(personnel.utilisateur.corps_id)]
            ?? dictionnaireContext?.corps.find(c => c.id === personnel.utilisateur.corps_id)
            ?? null;
        const typeContrat = plateformeDictionnaire?.types_contrat?.[String(personnel.utilisateur.type_contrat_id)]
            ?? dictionnaireContext?.typeContrat.find(t => t.id === personnel.utilisateur.type_contrat_id)
            ?? null;
        return typePersonnelLabel(corps?.acronyme, typeContrat?.nom, personnel.utilisateur.doctorant) == "Doctorant";
    });

    const autres = personnels.filter((personnel) => {
        const corps = plateformeDictionnaire?.corps?.[String(personnel.utilisateur.corps_id)]
            ?? dictionnaireContext?.corps.find(c => c.id === personnel.utilisateur.corps_id)
            ?? null;
        const typeContrat = plateformeDictionnaire?.types_contrat?.[String(personnel.utilisateur.type_contrat_id)]
            ?? dictionnaireContext?.typeContrat.find(t => t.id === personnel.utilisateur.type_contrat_id)
            ?? null;
        const label = typePersonnelLabel(corps?.acronyme, typeContrat?.nom, personnel.utilisateur.doctorant);
        return label !== "IT Statutaire" && label !== "IT CDD" && label !== "IT CDI" && label !== "Chercheur Statutaire" && label !== "Chercheur CDD" && label !== "Chercheur CDI" && label !== "Doctorant";
    });

    const personnelsInfoIncomplete = autres.filter((personnel) => {
        const corps = plateformeDictionnaire?.corps?.[String(personnel.utilisateur.corps_id)]
            ?? dictionnaireContext?.corps.find(c => c.id === personnel.utilisateur.corps_id)
            ?? null;
        const typeContrat = plateformeDictionnaire?.types_contrat?.[String(personnel.utilisateur.type_contrat_id)]
            ?? dictionnaireContext?.typeContrat.find(t => t.id === personnel.utilisateur.type_contrat_id)
            ?? null;
        return !canClassifyPersonnel(corps?.acronyme, typeContrat?.nom, personnel.utilisateur.doctorant);
    });

    const categories = [
        { titre: "Personnels IT statutaires de la plateforme", personnels: personnelsItStatutaire },
        { titre: "Personnels IT CDI de la plateforme", personnels: personnelsItCDI },
        { titre: "Personnels IT CDD de la plateforme", personnels: personnelsItCDD },
        { titre: "Personnels chercheurs statutaires opérant directement la plateforme", personnels: personnelsChercheursStatutaires },
        { titre: "Personnels chercheurs CDI opérant directement la plateforme", personnels: personnelsChercheursCDI },
        { titre: "Personnels chercheurs CDD opérant directement la plateforme", personnels: personnelsChercheursCDD },
        { titre: "Doctorants directement en formation auprès de la plateforme", personnels: doctorants },
        ...(personnelsInfoIncomplete.length > 0 ? [{ titre: "Classification non déterminable - informations incomplètes (type de contrat et corps requis)", personnels: personnelsInfoIncomplete }] : []),
    ];

    return (
        <Box sx={{ p: 1 }}>
            <Box sx={{ display: "flex", flexWrap: "wrap", alignItems: "center", justifyContent: "space-between", gap: 2, mb: 3 }}>
                <Typography variant="h6" component="h2">
                    Personnels actuels
                </Typography>
                <Box sx={{ pointerEvents: disabled ? "none" : "auto" }}>
                    <DialogAjoutPersonnel onAdd={handleAddPersonnel} />
                </Box>
            </Box>

            <Stack spacing={2.5}>
                {categories.map((categorie) => (
                    <Box component="section" key={categorie.titre}>
                        <Typography variant="subtitle1" component="h3" sx={{ fontWeight: 600, mb: 1 }}>
                            {categorie.titre}
                        </Typography>
                        {categorie.personnels.length === 0 ? (
                            <Typography variant="body2" color="text.secondary" sx={{ px: 2, py: 1.5, bgcolor: "action.hover", borderRadius: 1 }}>
                                Aucun agent dans cette catégorie.
                            </Typography>
                        ) : categorie.personnels.map((personnel) => (
                            <PersonnelCard
                                key={personnel.utilisateur_id}
                                personnel={personnel}
                                onDelete={() => handleDeletePersonnel(personnel.utilisateur_id)}
                                onQuotaUpdate={(number) => handleUpdateQuotite(personnel.utilisateur_id, number)}
                                onAgentUpdate={(agent) => handleUpdateAgent(personnel.utilisateur_id, agent)}
                                onResponsibilitiesUpdate={(responsable_scientifique, responsable_technique) =>
                                    handleUpdateResponsibilities(personnel.utilisateur_id, responsable_scientifique, responsable_technique)
                                }
                                disabled={disabled}
                            />
                        ))}
                    </Box>
                ))}
            </Stack>
            <Typography variant="h6" component="h2" sx={{ mt: 4 }}>
                Autres étudiants en formation longue sur la plateforme
            </Typography>
            <NombreTextFieldHint helperText="" name="nombre_autres_etudiants" label="Combien d’étudiants sont actuellement en formation directe auprès de la plateforme (stage recherche, Licence, Master, M2,BTS, DUT...) ?" />
            <Typography variant="h6" component="h2" sx={{ mt: 4 }}>
                Apprentis/alternants
            </Typography>
            <NombreTextFieldHint helperText="" name="nombre_apprentis_alternants" label="Combien d’apprentis/alternants sont actuellement en formation directe auprès de la plateforme ?" />
        </Box>
    )
}