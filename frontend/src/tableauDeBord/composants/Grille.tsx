import { Box } from "@mui/material";
import type { ReactNode } from "react";

/** Grille responsive : `colonnes` colonnes égales à partir de l'écran moyen. */
export function Grille({ colonnes = 2, children }: { colonnes?: number; children: ReactNode }) {
    return (
        <Box sx={{ display: "grid", gap: 1.5, gridTemplateColumns: { xs: "1fr", lg: `repeat(${colonnes}, minmax(0, 1fr))` } }}>
            {children}
        </Box>
    );
}

export function Rangee({ children }: { children: ReactNode }) {
    return <Box sx={{ display: "flex", gap: 1.5, flexWrap: "wrap" }}>{children}</Box>;
}
