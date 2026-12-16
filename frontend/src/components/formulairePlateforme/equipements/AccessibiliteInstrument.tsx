import { useContext } from "react";
import { DictionnaireContext } from "../../../context/dictionnaireContext";
import type { PlateformeDictionnaire } from "../../../services/plateformeService";
import SelectDictionnaireInstrument from "./SelectDictionnaireInstrument";
import OptionInstrumentCard from "./OptionInstrumentCard";

export function AccessibiliteInstrumentCard({ accessibilite, dictionnaireDistant }: {
    accessibilite?: string | null;
    dictionnaireDistant?: PlateformeDictionnaire;
}) {
    const { accessibilitesInstrument, accessibilitesInstrumentStatut } = useContext(DictionnaireContext);
    return (
        <OptionInstrumentCard
            code={accessibilite}
            label="Accessibilité"
            options={accessibilitesInstrument}
            statut={accessibilitesInstrumentStatut}
            optionsDistantes={dictionnaireDistant?.accessibilites_instrument}
            inconnu="Accessibilité inconnue"
            indisponible="Accessibilité indisponible"
        />
    );
}

export default function AccessibiliteInstrument() {
    const { accessibilitesInstrument, accessibilitesInstrumentStatut } = useContext(DictionnaireContext);

    return (
        <SelectDictionnaireInstrument
            name="accessibilite"
            label="Accessibilité de l'équipement"
            options={accessibilitesInstrument}
            statut={accessibilitesInstrumentStatut}
            messageErreur="Impossible de charger les options d'accessibilité."
        />
    );
}
