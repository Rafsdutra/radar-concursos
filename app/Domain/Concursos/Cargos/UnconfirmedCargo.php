<?php

declare(strict_types=1);

namespace App\Domain\Concursos\Cargos;

use App\Domain\Normalization\TextNormalizer;

/**
 * Nome que as regras não confirmam como cargo: sem vaga nem salário e sem começar por uma ocupação
 * ("Analista", "Professor", "Agente"...). NotACargo descarta o que certamente não é cargo; isto marca
 * o que sobra em dúvida ("Atenção e vigilância", "Prestador de serviços à Justiça Eleitoral"), que vai
 * para a verificação pela IA. Só esses nomes podem ser removidos por ela.
 */
final class UnconfirmedCargo
{
    /** Primeira palavra de nomes de cargo (normalizada, sem acento). */
    private const string OCUPACAO = '/^(?:analistas?|tecnic[oa]s?|professor(?:a|es)?|agentes?|auxiliar(?:es)?|assistentes?|auditor(?:a|es)?'
        . '|medic[oa]s?|enfermeir[oa]s?|engenheir[oa]s?|fiscal|fiscais|guardas?|motoristas?|operador(?:a|es)?|oficia(?:l|is)|escriv[aã]o|escrivaes'
        . '|delegad[oa]s?|investigador(?:a|es)?|procurador(?:a|es)?|advogad[oa]s?|contador(?:a|es)?|psicolog[oa]s?|nutricionistas?'
        . '|farmaceutic[oa]s?|fisioterapeutas?|fonoaudiolog[oa]s?|odontolog[oa]s?|cirurgi[aã]o|cirurgioes|dentistas?|veterinari[oa]s?'
        . '|biolog[oa]s?|biomedic[oa]s?|arquitet[oa]s?|geolog[oa]s?|administrador(?:a|es)?|economistas?|secretari[oa]s?|recepcionistas?'
        . '|vigias?|vigilantes?|zelador(?:a|es)?|serventes?|merendeiras?|cozinheir[oa]s?|pedreiros?|eletricistas?|mecanic[oa]s?|operari[oa]s?'
        . '|coveiros?|garis?|jardineir[oa]s?|monitor(?:a|es)?|cuidador(?:a|es)?|educador(?:a|es)?|pedagog[oa]s?|orientador(?:a|es)?'
        . '|supervisor(?:a|es)?|coordenador(?:a|es)?|diretor(?:a|es)?|inspetor(?:a|es)?|perit[oa]s?|papiloscopistas?|policia(?:l|is)'
        . '|soldados?|bombeir[oa]s?|juiz|juiza|juizes|promotor(?:a|es)?|defensor(?:a|es)?|tabeli[aã]o|escriturari[oa]s?|digitador(?:a|es)?'
        . '|telefonistas?|almoxarifes?|bibliotecari[oa]s?|arquivistas?|programador(?:a|es)?|desenvolvedor(?:a|es)?|especialistas?'
        . '|pesquisador(?:a|es)?|docentes?|tradutor(?:a|es)?|interpretes?|musicos?|jornalistas?|publicitari[oa]s?|designers?|topografos?'
        . '|estatistic[oa]s?|atuari[oa]s?|consultor(?:a|es)?|controlador(?:a|es)?|gestor(?:a|es)?|ouvidor(?:a|es)?|tesoureir[oa]s?'
        . '|cadastrador(?:a|es)?|entrevistador(?:a|es)?|recenseador(?:a|es)?|visitador(?:a|es)?|atendentes?|porteir[oa]s?|copeir[oa]s?'
        . '|lavadeiras?|costureiras?|borracheiros?|soldador(?:es)?|torneiros?|marceneiros?|carpinteiros?|pintor(?:es)?|encanador(?:es)?'
        . '|tratoristas?|maquinistas?|pilotos?|comissari[oa]s?|estagiari[oa]s?|residentes?|preceptor(?:a|es)?|instrutor(?:a|es)?'
        . '|treinador(?:a|es)?|condutor(?:a|es)?|sargentos?|cabos?|tenentes?|capit[aã]o|alun[oa]s?|cadetes?|sociologos?|historiador(?:a|es)?'
        . '|terapeutas?|ortoptistas?|radiologistas?|tecnologos?|quimic[oa]s?|fisic[oa]s?|geografos?|zootecnistas?|agronom[oa]s?'
        . '|assessor(?:a|es)?|chefes?|gerentes?|conselheir[oa]s?|vereador(?:a|es)?|servidor(?:a|es)?|trabalhador(?:a|es)?|ajudantes?'
        . '|artifices?|artesa[oa]s?|vaqueiros?|calceteiros?|pescador(?:es)?|acompanhantes?|parteiras?|socorristas?|brigadistas?|salva-vidas'
        . '|inspetor(?:a|es)?|regente|regentes|maestro|bailarin[oa]s?|atores?|atriz|fotografos?|cinegrafistas?|locutor(?:a|es)?|revisor(?:a|es)?'
        . '|redator(?:a|es)?|editor(?:a|es)?|ilustrador(?:a|es)?|cartografos?|meteorologistas?|oceanografos?|odontologos?|enologos?)\b/';

    public static function matches(string $nome, bool $temVagaOuSalario): bool
    {
        if ($temVagaOuSalario || $nome === GenericCargo::NAME) {
            return false;
        }

        return preg_match(self::OCUPACAO, TextNormalizer::normalize($nome)) !== 1;
    }
}
