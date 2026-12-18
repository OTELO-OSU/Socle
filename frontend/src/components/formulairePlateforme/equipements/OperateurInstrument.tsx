import { useContext } from "react";
import { DictionnaireContext } from "../../../context/dictionnaireContext";
import type { PlateformeDictionnaire } from "../../../services/plateformeService";
import OptionInstrumentCard from "./OptionInstrumentCard";
import SelectDictionnaireInstrument from "./SelectDictionnaireInstrument";

export function OperateurInstrumentCard({ operateur, dictionnaireDistant }: {
    operateur?: string | null;
    dictionnaireDistant?: PlateformeDictionnaire;
}) {
    const { operateursInstrument, operateursInstrumentStatut } = useContext(DictionnaireContext);

    return (
        <OptionInstrumentCard
            code={operateur}
            label="Opérateur"
            options={operateursInstrument}
            statut={operateursInstrumentStatut}
            optionsDistantes={dictionnaireDistant?.operateurs_instrument}
            inconnu="Opérateur inconnu"
            indisponible="Opérateur indisponible"
        />
    );
}

export default function OperateurInstrument() {
    const { operateursInstrument, operateursInstrumentStatut } = useContext(DictionnaireContext);

    return (
        <SelectDictionnaireInstrument
            name="operateur"
            label="Opérateur"
            options={operateursInstrument}
            statut={operateursInstrumentStatut}
            messageErreur="Impossible de charger les options d'opérateur."
        />
    );
}
