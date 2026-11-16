<?php

declare(strict_types=1);

namespace App\Domain\Normalization;

use App\Domain\Concursos\Cargos\GenericCargo;
use App\Domain\Enums\Escolaridade;
use App\Domain\Enums\Formacao;

/**
 * Infere a formação exigida por um cargo a partir do nome e da escolaridade.
 *
 * - TI (pelo TiDetector) → TI; Técnico em Enfermagem (TecnicoEnfermagemDetector) → técnico em enfermagem.
 * - Nomes que exigem formação própria (Médico, Professor, Engenheiro, Técnico em X...) → específica.
 * - Nomes de carreiras que aceitam qualquer graduação/curso (Analista Administrativo, Escrivão,
 *   Agente de Polícia, Soldado...) → qualquer área.
 * - Nível médio sem curso técnico → qualquer área.
 * - Superior sem sinal claro → null (a confirmar no edital).
 */
final class FormacaoClassifier
{
    /** Exigem formação/registro profissional próprio (fora de TI). */
    private const string ESPECIFICA = '/\b('
        . 'medic[oa]|enfermeir[oa]|enfermagem|professor[a]?|docente|pedagog[oa]|magisterio|educador|monitor de (creche|educacao)'
        . '|engenheir[oa]|arquitet[oa]|advogad[oa]|procurador[a]?|juiz|promotor|defensor|delegad[oa]|tabeli'
        . '|contador[a]?|contabil|psicolog[oa]|nutricionista|farmaceutic[oa]|farmacia|fisioterapeuta|fonoaudiolog[oa]'
        . '|odontolog[oa]|dentista|cirurgia|cirurgiao|saude bucal|veterinari[oa]|biolog[oa]|biomedic[oa]|assistente social'
        . '|terapeuta|bibliotecari[oa]|jornalista|economista|administrador[a]?|agronom[oa]|geolog[oa]|quimic[oa]'
        . '|estatistic[oa]|educacao fisica|radiolog|laborator|patologia|nutricao|obstetr|pediatr|ginecolog|psiquiatr'
        . '|anestesi|cardiolog|ortoped|oftalmolog|dermatolog|neurolog|urolog|clinico geral|plantonista|sanitarista'
        . '|interprete de libras|tradutor|musico|maestro|zootecnista|engenharia|arquitetura|direito|topografo'
        . '|psicopedagog|coordenador pedagogic|supervisor escolar|orientador educacional|consultorio dentario|protetico'
        // Disciplinas que aparecem como "cargo" em listas de professores ("Professor de: Matemática; ...")
        . '|lingua portuguesa|matematica|historia|geografia|ciencias|artes|lingua inglesa|ingles|espanhol|fisica|quimica'
        . '|biologia|filosofia|sociologia|series iniciais|anos iniciais|educacao infantil|ensino religioso|literatura'
        . ')/';

    /** Carreiras que tipicamente aceitam qualquer graduação/curso. */
    private const string QUALQUER_AREA = '/\b('
        . 'agente administrativ|assistente administrativ|auxiliar administrativ|oficial administrativ|tecnico administrativ'
        . '|analista administrativ|analista de gestao|gestor publico|gestao governamental|politicas publicas'
        . '|escriturari|escrevente|recepcionista|telefonista|digitador|secretari[oa] escolar|agente de fiscalizacao'
        . '|tecnico judiciario|analista judiciario( - | )?(area )?(administrativa|judiciaria sem especialidade)'
        . '|auditor fiscal|fiscal de tributos|fiscal de rendas|agente fiscal|fiscal municipal|fiscal de posturas'
        . '|agente de policia|escrivao|investigador|inspetor de policia|papiloscopista|soldado|policial|agente penitenciari'
        . '|policial penal|agente de seguranca|guarda municipal|guarda civil|agente de transito|bombeiro militar'
        . '|recenseador|agente censitario|agente de pesquisas|oficial de chancelaria|assistente legislativ|auxiliar legislativ'
        . '|tecnico legislativ|agente legislativ|assistente de gestao|agente de apoio|auxiliar de secretaria'
        . '|^fiscal\b|fiscal de obras|fiscal sanitari|fiscal ambiental|fiscal tributari|agente comunitario de saude'
        . '|agente de combate (a|as) endemias|agente de endemias|monitor\b|monitor escolar|monitor de escola|agente educacional'
        . '|auxiliar de sala|atendente de creche|auxiliar de creche|secretari[oa] de escola|cuidador|atendente de (atendimento|balcao)|agente de saude'
        . ')/';

    public static function classify(string $cargo, ?Escolaridade $escolaridade, bool $isTi, bool $isTecEnfermagem = false): ?Formacao
    {
        if ($isTi) {
            return Formacao::Ti;
        }
        if ($isTecEnfermagem) {
            return Formacao::TecnicoEnfermagem;
        }

        $t = TextNormalizer::normalize($cargo);
        if ($t === '' || $t === GenericCargo::KEY) {
            return null;
        }

        if (preg_match(self::QUALQUER_AREA, $t)) {
            return Formacao::QualquerArea;
        }

        // "Técnico em X" (não TI) exige curso técnico específico.
        if ($escolaridade === Escolaridade::Tecnico || preg_match('/^tecnico (em|de)\b/', $t)) {
            return Formacao::Especifica;
        }

        if (preg_match(self::ESPECIFICA, $t)) {
            return Formacao::Especifica;
        }

        // Nível médio (ou abaixo) sem curso específico identificado: não exige formação.
        if ($escolaridade === Escolaridade::Medio || $escolaridade === Escolaridade::Fundamental) {
            return Formacao::QualquerArea;
        }

        return null;
    }
}
