<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261126134300 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Ajoute les dates de dernière validation et de dernier enregistrement des plateformes';
    }

    public function up(Schema $schema): void
    {
        // Résout les identifiants de plateforme concernés par une ligne.
        // La fonction gère les tables directement liées à l'historique et
        // les tables liées via instrument ou poste_futur.
        $this->addSql(<<<'SQL'
    CREATE FUNCTION resolve_plateforme_id(p_table TEXT, p_row JSONB)
    RETURNS INTEGER
    LANGUAGE plpgsql
    AS $$
    DECLARE
        v_id INTEGER;
    BEGIN
        CASE p_table
            WHEN 'plateforme_historique' THEN
                v_id := (p_row->>'plateforme_id')::INTEGER;

            WHEN 'contribution_tutelle',
                 'instrument',
                 'plateforme_historique_personnel',
                 'plateforme_historique_tutelle',
                 'poste_futur',
                 'publications' THEN
                SELECT ph.plateforme_id
                INTO v_id
                FROM plateforme_historique ph
                WHERE ph.id = (p_row->>'plateforme_historique_id')::INTEGER;

            WHEN 'financement_instrument' THEN
                SELECT ph.plateforme_id
                INTO v_id
                FROM instrument i
                JOIN plateforme_historique ph
                    ON ph.id = i.plateforme_historique_id
                WHERE i.id = (p_row->>'instrument_id')::INTEGER;

            WHEN 'instrument_mutualisation' THEN
                SELECT ph.plateforme_id
                INTO v_id
                FROM instrument i
                JOIN plateforme_historique ph
                    ON ph.id = i.plateforme_historique_id
                WHERE i.id = (p_row->>'instrument_source_id')::INTEGER;

            WHEN 'poste_futur_bap',
                 'poste_futur_emploi_type' THEN
                SELECT ph.plateforme_id
                INTO v_id
                FROM poste_futur pf
                JOIN plateforme_historique ph
                    ON ph.id = pf.plateforme_historique_id
                WHERE pf.id = (p_row->>'poste_futur_id')::INTEGER;

            ELSE
                v_id := NULL;
        END CASE;

        RETURN v_id;
    END;
    $$;
SQL);

        $this->addSql(<<<'SQL'
    CREATE FUNCTION touch_plateforme_from_child()
    RETURNS TRIGGER
    LANGUAGE plpgsql
    AS $$
    DECLARE
        v_old_id INTEGER;
        v_new_id INTEGER;
    BEGIN
        IF TG_OP <> 'INSERT' THEN
            v_old_id := resolve_plateforme_id(TG_TABLE_NAME, to_jsonb(OLD));
        END IF;

        IF TG_OP <> 'DELETE' THEN
            v_new_id := resolve_plateforme_id(TG_TABLE_NAME, to_jsonb(NEW));
        END IF;

        -- Marque l'ancienne plateforme, si elle existe.
        IF v_old_id IS NOT NULL THEN
            UPDATE plateforme
            SET date_dernier_enregistrement = CURRENT_TIMESTAMP
            WHERE id = v_old_id;
        END IF;

        -- Marque la nouvelle plateforme seulement si elle est différente.
        IF v_new_id IS NOT NULL
           AND v_new_id IS DISTINCT FROM v_old_id THEN
            UPDATE plateforme
            SET date_dernier_enregistrement = CURRENT_TIMESTAMP
            WHERE id = v_new_id;
        END IF;

        IF TG_OP = 'DELETE' THEN
            RETURN OLD;
        END IF;

        RETURN NEW;
    END;
    $$;
SQL);

        // Toute modification d'une ligne d'historique touche la plateforme.
        $this->addSql(<<<'SQL'
            CREATE FUNCTION touch_plateforme_from_historique()
            RETURNS TRIGGER
            LANGUAGE plpgsql
            AS $$
            BEGIN
                IF TG_OP = 'INSERT' THEN
                    UPDATE plateforme
                    SET date_dernier_enregistrement = CURRENT_TIMESTAMP
                    WHERE id = NEW.plateforme_id;

                ELSIF TG_OP = 'DELETE' THEN
                    UPDATE plateforme
                    SET date_dernier_enregistrement = CURRENT_TIMESTAMP
                    WHERE id = OLD.plateforme_id;

                ELSE --update
                    UPDATE plateforme
                    SET date_dernier_enregistrement = CURRENT_TIMESTAMP
                    WHERE id = OLD.plateforme_id;

                END IF;

                IF TG_OP = 'DELETE' THEN
                    RETURN OLD;
                END IF;

                RETURN NEW;
            END;
            $$;
        SQL);

        // Date de validation : uniquement au passage brouillon=true -> false.
        $this->addSql(<<<'SQL'
            CREATE FUNCTION set_date_derniere_validation()
            RETURNS TRIGGER
            LANGUAGE plpgsql
            AS $$
            BEGIN
                IF OLD.brouillon IS TRUE AND NEW.brouillon IS FALSE THEN
                    UPDATE plateforme
                    SET date_derniere_validation = CURRENT_TIMESTAMP,
                        date_dernier_enregistrement = CURRENT_TIMESTAMP
                    WHERE id = NEW.plateforme_id;
                END IF;

                RETURN NEW;
            END;
            $$;
        SQL);

        $this->addSql(<<<'SQL'
            CREATE TRIGGER trg_plateforme_historique_touch
            AFTER INSERT OR UPDATE OR DELETE ON plateforme_historique
            FOR EACH ROW
            EXECUTE FUNCTION touch_plateforme_from_historique()
        SQL);

        $this->addSql(<<<'SQL'
            CREATE TRIGGER trg_plateforme_historique_validation
            AFTER UPDATE OF brouillon ON plateforme_historique
            FOR EACH ROW
            WHEN (OLD.brouillon IS DISTINCT FROM NEW.brouillon)
            EXECUTE FUNCTION set_date_derniere_validation()
        SQL);

        // Tables directement rattachées à plateforme_historique.
        foreach (
            [
                'contribution_tutelle',
                'instrument',
                'plateforme_historique_personnel',
                'plateforme_historique_tutelle',
                'poste_futur',
                'publications',
                'financement_instrument',
                'instrument_mutualisation',
                'poste_futur_bap',
                'poste_futur_emploi_type',
            ] as $table
        ) {
            $this->addSql(sprintf(
                'CREATE TRIGGER trg_%s_touch_plateforme
                 AFTER INSERT OR UPDATE OR DELETE ON %s
                 FOR EACH ROW
                 EXECUTE FUNCTION touch_plateforme_from_child()',
                $table,
                $table,
            ));
        }
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TRIGGER IF EXISTS trg_plateforme_historique_validation ON plateforme_historique');
        $this->addSql('DROP TRIGGER IF EXISTS trg_plateforme_historique_touch ON plateforme_historique');

        foreach (
            [
                'contribution_tutelle',
                'instrument',
                'plateforme_historique_personnel',
                'plateforme_historique_tutelle',
                'poste_futur',
                'publications',
                'financement_instrument',
                'instrument_mutualisation',
                'poste_futur_bap',
                'poste_futur_emploi_type',
            ] as $table
        ) {
            $this->addSql(sprintf(
                'DROP TRIGGER IF EXISTS trg_%s_touch_plateforme ON %s',
                $table,
                $table,
            ));
        }

        $this->addSql('DROP FUNCTION IF EXISTS touch_plateforme_updated_at()');
        $this->addSql('DROP FUNCTION IF EXISTS set_date_derniere_validation()');
        $this->addSql('DROP FUNCTION IF EXISTS touch_plateforme_from_historique()');
        $this->addSql('DROP FUNCTION IF EXISTS touch_plateforme_from_child()');
        $this->addSql('DROP FUNCTION IF EXISTS resolve_plateforme_id(TEXT, JSONB)');
    }
}
