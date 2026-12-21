<?php
declare(strict_types=1);

require_once __DIR__ . '/Contratos.php';

/*
 * Ponto de encaixe dos conectores oficiais. Não finge conexão: se alguém ligar o modo 'real'
 * sem o conector implementado e credenciado, a chamada falha com uma explicação clara.
 * O que cada órgão exige está em docs/INTEGRACOES.md.
 */
final class ConectorReal implements SinanGateway, CiatoxGateway, RegulacaoGateway
{
    private const REQUISITOS = [
        'sinan'     => 'Envio ao SINAN exige credenciamento da secretaria de saúde (via e-SUS Sinan / RNDS, com certificado digital). Não há API pública.',
        'ciatox'    => 'CIATox atende por telefone (Disque-Intoxicação 0800 722 6001) e por convênio com cada centro. Não há API pública.',
        'regulacao' => 'Integração com o SAMU depende do sistema de regulação usado pela central municipal ou regional e de acordo formal com ela.',
    ];

    public function __construct(private string $sistema) {}

    private function falhar(): never
    {
        throw new IntegracaoErro('Conector real não habilitado. ' . (self::REQUISITOS[$this->sistema] ?? ''));
    }

    public function enviarNotificacao(array $ficha): array { $this->falhar(); }
    public function consultarNotificacao(string $numero): array { $this->falhar(); }
    public function solicitarTeleconsultoria(array $caso): array { $this->falhar(); }
    public function abrirChamado(array $caso): array { $this->falhar(); }
    public function consultarChamado(string $chamado): array { $this->falhar(); }
}
