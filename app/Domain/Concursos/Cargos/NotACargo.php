<?php

declare(strict_types=1);

namespace App\Domain\Concursos\Cargos;

use App\Domain\Normalization\TextNormalizer;

/**
 * Texto que chega como "cargo" mas não é: valor de taxa ou salário ("R$ 100,00 para nível
 * superior", "R$ 3.952"), título de seção da notícia ("Requisitos", "Prova objetiva", "Data da
 * prova"), nível de escolaridade sozinho ("Nível Médio / Técnico") ou uma frase da matéria
 * ("Total de 3.652 vagas em 2025").
 *
 * Conservador: um nome de cargo de verdade que só *contém* essas palavras ("Estagiário Nível
 * Superior", "Professor Nível II", "Agente de Combate às Endemias") passa.
 */
final class NotACargo
{
    /** Seções e campos de notícia/edital que aparecem sozinhos na lista de cargos. */
    private const string SECAO = '/^(?:requisitos?|pre-?requisitos?|escolaridade(?:\/pre-?requisitos?)?|grau de escolaridade|remuneracao|salarios?|vencimentos?|beneficios?|vagas?|cargos?|inscricoes|periodo de inscricoes?|taxas?(?: de inscricao)?|valor da inscricao|data da prova|datas?|provas?(?: (?:objetiva|discursiva|dissertativa|pratica|oral|de titulos|de redacao|de aptidao fisica))?|redacao|etapas?|fases?|cronograma|resumo(?: do (?:edital|concurso))?|edital|banca(?: organizadora)?|jornada(?: de trabalho)?|carga horaria|lotacao|atribuicoes|como se inscrever|sobre o concurso|validade)$/';

    /** Nível de escolaridade sem cargo: "Nível Médio / Técnico", "Nível E", "Nível superior completo". */
    private const string NIVEL = '/^(?:nivel|niveis|ensino)(?: (?:de|e|ou|\/|-|fundamental|medio|tecnico|superior|alfabetizado|intermediario|basico|auxiliar|completo|incompleto|[a-e]))+$/';

    /** Começo de frase, não de nome: "Total de 3.652 vagas", "Uma única taxa...", "Experiência comprovada...". */
    private const string FRASE = '/^(?:total de|uma unica|um total|confira|saiba|veja|aprovado|aprovada|experiencia|possuir|ter |ser |estar |democratizacao|mais de \d|ate \d|cursos? |curso$|estudo de caso|participacao em|cronograma|perfil da banca|por onde|dicas?\b|como (?:estudar|se preparar))/';

    /**
     * Etapa do concurso, nunca cargo: "Prova de Língua Portuguesa", "Avaliação psicológica", "Exame
     * médico admissional", "Teste de aptidão física", "Investigação social", "Data da prova objetiva".
     */
    private const string ETAPA = '/^(?:provas?|avaliacao|avaliacoes|exames?|testes?|investigacao social|curso de formacao|data d[aeo]s?)\b/';

    /**
     * Disciplina da prova: "Língua Portuguesa", "Conhecimentos Específicos", "Noções de Direito
     * Administrativo", "Raciocínio Lógico". Ambígua: "Matemática" também é área de Professor, por isso
     * só é descartada sem vagas nem salário (ver rejects()).
     */
    private const string DISCIPLINA = '/^(?:lingua (?:portuguesa|inglesa|espanhola|estrangeira)|matematica|raciocinio[ -]logico|conhecimentos?\b|nocoes\b|legislacao\b|atualidades|informatica(?: basica)?$|execucao penal$|etica\b)/';

    /** Fórmula de nota do edital: "PT = nota da Prova de Títulos", "MF = média do RF". */
    private const string FORMULA = '/^\S{1,5}\s*=\s/u';

    /**
     * O que entra como cargo e não é, sabendo se o item tem vaga ou salário: a disciplina da prova
     * só é descartada sem eles ("Matemática" com 17 vagas é área de Professor).
     */
    public static function rejects(string $nome, bool $temVagaOuSalario): bool
    {
        return self::matches($nome)
            || (! $temVagaOuSalario && preg_match(self::DISCIPLINA, TextNormalizer::normalize($nome)) === 1);
    }

    public static function matches(string $nome): bool
    {
        $nome = trim($nome);
        if ($nome === '' || str_contains($nome, 'R$') || str_contains($nome, '?') || preg_match('/^\p{Ll}/u', $nome) === 1
            || preg_match(self::FORMULA, $nome) === 1) {
            return true;
        }
        $n = TextNormalizer::normalize($nome);

        return $n === ''
            || preg_match('/^[\d\s.,\/-]+$/', $n) === 1
            || preg_match(self::SECAO, $n) === 1
            || preg_match(self::NIVEL, $n) === 1
            || preg_match(self::FRASE, $n) === 1
            || preg_match(self::ETAPA, $n) === 1
            || preg_match('/\bconcursos?\b|\bvagas? em \d{4}\b|\bdedica/', $n) === 1;
    }
}
