import { Box } from "@mui/material";
import { useWatch } from "react-hook-form";
import NombreTextFieldHint from "../../NombreTextFieldHint";

export default function MontantFonctionnement({ label, name, helperText }: { label: string; name: string; helperText: string }) {
    const montant: number | null | undefined = useWatch({ name });

    return (
        <NombreTextFieldHint
            label={label}
            name={name}
            helperText={helperText}
            inputHelperText={(montant ?? 0) >= 1000
                ? <Box component="span" sx={{ color: "warning.main" }}>Attention : le montant est en k€ (1 k€ = 1 000 €), et non en €.</Box>
                : undefined}
            labelTF="Coût"
            slotProps={{ input: { endAdornment: "k€" } }}
        />
    );
}
