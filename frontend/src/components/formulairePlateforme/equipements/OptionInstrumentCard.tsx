import { Grid, Typography } from "@mui/material";
import type { StatutDictionnaire } from "../../../provider/DictionnaireProvider";
import type { OptionInstrument } from "../../../services/dictionnaireService";

export default function OptionInstrumentCard({ code, label, options, statut, optionsDistantes, inconnu, indisponible }: {
    code?: string | null;
    label: string;
    options: OptionInstrument[];
    statut: StatutDictionnaire;
    optionsDistantes?: Record<string, string>;
    inconnu: string;
    indisponible: string;
}) {
    let valeur = "Non renseigné";
    if (code) {
        if (optionsDistantes) {
            valeur = optionsDistantes[code] ?? `${inconnu} (${code})`;
        } else if (statut === "chargement") {
            valeur = "Chargement...";
        } else if (statut === "erreur") {
            valeur = indisponible;
        } else {
            valeur = options.find((option) => option.value === code)?.label ?? `${inconnu} (${code})`;
        }
    }

    return (
        <Grid size={{ xs: 12, sm: 6 }}>
            <Typography variant="body2" color="text.secondary">{label}</Typography>
            <Typography variant="body1">{valeur}</Typography>
        </Grid>
    );
}
