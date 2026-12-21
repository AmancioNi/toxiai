<?php
declare(strict_types=1);

/*
 * Contratos das "pontes" com sistemas do governo.
 * Cada sistema tem uma interface. A central só conversa com a interface; trocar a
 * implementação simulada pela real é uma linha em app/config.php ('integracoes').
 * Toda chamada passa por Pontes::chamar(), que grava requisição e resposta em integracao_log.
 */

/** SINAN: notificação compulsória de acidente por animal peçonhento. */
interface SinanGateway
{
    /** @return array{numero:string, situacao:string, mensagem:string} */
    public function enviarNotificacao(array $ficha): array;
    public function consultarNotificacao(string $numero): array;
}

/** CIATox: Centro de Informação e Assistência Toxicológica (teleconsultoria para profissionais). */
interface CiatoxGateway
{
    /** @return array{protocolo:string, orientacao:string, soros_referencia:array, contato:string} */
    public function solicitarTeleconsultoria(array $caso): array;
}

/** Regulação / SAMU 192: abre e acompanha um chamado. */
interface RegulacaoGateway
{
    /** @return array{chamado:string, situacao:string, previsao_min:?int, mensagem:string} */
    public function abrirChamado(array $caso): array;
    public function consultarChamado(string $chamado): array;
}

/** CNES: Cadastro Nacional de Estabelecimentos de Saúde. */
interface CnesGateway
{
    public function buscarPorCodigo(string $cnes): ?array;
    /** @param string $codigoMunicipio código IBGE de 6 dígitos */
    public function listarPorMunicipio(string $codigoMunicipio, int $limite = 20): array;
}

/** Erro de integração com mensagem que pode ser mostrada à operadora. */
class IntegracaoErro extends RuntimeException {}
