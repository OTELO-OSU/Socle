import { symfony } from "../utils/axios";

export interface ContactPayload {
    nom: string;
    prenom: string;
    email: string;
    message: string;
}

export const envoyerContact = async (payload: ContactPayload): Promise<void> => {
    await symfony.post('/contact', payload);
};
