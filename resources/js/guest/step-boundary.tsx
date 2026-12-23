import { Component, type ReactNode } from 'react';

/**
 * Limite d'erreur d'une étape chargée à la demande : si son chunk ne charge pas (réseau coupé, déploiement qui a changé les
 * noms de fichiers), seule l'étape est remplacée par un court message ; le reste de la page reste utilisable (m427).
 * Le message vient du dictionnaire d'entrée, pas du chunk qui a échoué.
 */
export class StepBoundary extends Component<
    { message: string; children: ReactNode },
    { failed: boolean }
> {
    state = { failed: false };

    static getDerivedStateFromError() {
        return { failed: true };
    }

    render() {
        if (this.state.failed) {
            return (
                <p
                    role="status"
                    data-test="step-load-error"
                    className="mt-10 border-t border-border pt-6 text-lg text-muted-foreground"
                >
                    {this.props.message}
                </p>
            );
        }

        return this.props.children;
    }
}
