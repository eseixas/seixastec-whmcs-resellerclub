<?php
namespace SeixasTec\Rc;

/** Mensagem escrita para o cliente. O texto das outras exceções fica só no Activity Log. */
class Aviso extends \RuntimeException
{
}

/**
 * Contas de e-mail de um pedido, gerenciadas pelo titular na página do serviço.
 * O pedido vem sempre do vínculo do serviço, e a conta precisa estar na lista desse pedido.
 */
class Contas
{
    private const SEM_CONTAS = 'No Records found'; // visto na API real em página além do fim
    /** operação => descrição no Activity Log */
    public const OPERACOES = [
        'criar' => 'criar a caixa', 'encaminhar' => 'criar o encaminhamento', 'redefinir' => 'redefinir a senha de', 'trocar' => 'trocar a senha de',
        'suspender' => 'suspender', 'reativar' => 'reativar', 'excluir' => 'excluir', 'adicionar' => 'adicionar destinos em', 'remover' => 'remover um destino de',
    ];
    /** Operações que criam conta: o formulário traz só o nome, em nome_conta. As outras trazem o endereço, em email. */
    public const NOVAS = ['criar', 'encaminhar'];
    /** Nomes aceitos para a senha redefinida, sem maiúsculas, hífen e sublinhado. PRESUMIDOS: kb/answer/1118 não informa o nome. */
    private const CAMPOS_SENHA = ['newpassword', 'newpasswd', 'password', 'passwd'];
    private Pedidos $pedidos;

    public function __construct(private Api $api)
    {
        $this->pedidos = new Pedidos($api);
    }

    /** @return array{contas:array,caixas:int,limite:?int,dominio:string} */
    public function listar(array $p): array
    {
        $v = $this->pedidos->email($p);
        $dominio = strtolower(trim($p['domain']));
        $contas = $this->buscar((int) $v->pedido, $dominio);
        return ['contas' => array_values($contas), 'caixas' => self::caixas($contas), 'limite' => $v->contas === null ? null : (int) $v->contas, 'dominio' => $dominio];
    }

    /** @return array{texto:string,conta:string,senha:?string,campos:string} Quem chama segura a trava do serviço. */
    public function executar(array $p, string $operacao, array $form): array
    {
        if (!isset(self::OPERACOES[$operacao])) {
            throw new Aviso('Ação desconhecida. Nada foi alterado.');
        }
        $v = $this->pedidos->email($p, $operacao === 'criar'); // com pendência, a quantidade contratada é incerta
        $dominio = strtolower(trim($p['domain']));
        $contas = $this->buscar((int) $v->pedido, $dominio);
        $nova = in_array($operacao, self::NOVAS, true);
        $email = $nova ? self::endereco(self::campo($form, 'nome_conta'), $dominio) : strtolower(trim(self::campo($form, 'email')));
        $conta = $contas[$email] ?? null;
        if ($nova && $conta) {
            throw new Aviso("A conta $email já existe. Nada foi alterado.");
        }
        if (!$nova && !$conta) {
            throw new Aviso('Essa conta não existe mais neste serviço. Nada foi alterado.');
        }
        if (in_array($operacao, ['redefinir', 'trocar'], true) && !$conta['caixa']) {
            throw new Aviso('Conta só de encaminhamento não tem senha. Nada foi alterado.');
        }
        [$metodo, $params, $texto] = match ($operacao) {
            'criar' => ['add', $this->nova($p, $v, $contas, $form), "Caixa $email criada."],
            'encaminhar' => ['add-forward-only-account', ['forwards' => implode(',', self::destinos($form, $email))], "Encaminhamento $email criado."],
            'redefinir' => ['reset-password', [], "Senha de $email redefinida."],
            'trocar' => ['change-password', self::troca($form), "Senha de $email trocada."],
            'suspender' => ['suspend', $conta['ativa'] ? [] : throw new Aviso("A conta $email não está ativa. Nada foi alterado."), "Conta $email suspensa."],
            'reativar' => ['unsuspend', $conta['reativavel'] ? [] : throw new Aviso("A conta $email não está suspensa. Nada foi alterado."), "Conta $email reativada."],
            'excluir' => ['delete', strtolower(trim(self::campo($form, 'confirmacao'))) === $email ? [] : throw new Aviso('O endereço digitado não é o da conta. Nada foi excluído.'), "Conta $email excluída."],
            'adicionar' => ['add-admin-forwards', ['forwards' => implode(',', array_diff(self::destinos($form, $email), $conta['destinos']) ?: throw new Aviso('Esses destinos já estão na conta. Nada foi alterado.'))], "Destinos adicionados em $email."],
            'remover' => ['delete-admin-forwards', ['forwards' => self::removivel($form, $conta)], "Destino removido de $email."],
        };
        $this->pedidos->inalterado($p, $v);
        try {
            $r = $this->api->executar("mail/user/$metodo.json", ['order-id' => $v->pedido, 'email' => $conta['original'] ?? $email] + $params);
        } catch (DominioNaoConfirmado $e) {
            throw new Aviso("O domínio $dominio ainda não foi confirmado, e nada foi alterado. Crie no DNS dele o registro TXT (SPF) que está na lista de registros DNS desta página. A propagação pode demorar: aguarde e tente de novo.", 0, $e);
        } catch (ApiException $e) {
            throw new Aviso($e->getCode() === 0
                ? "Não recebemos a confirmação da ResellerClub sobre $email. A ação pode ter sido feita: confira a lista antes de repetir."
                : 'A ResellerClub recusou a ação, e nada foi alterado.' . (in_array($operacao, ['criar', 'trocar'], true) ? ' Confira os dados e as senhas informadas; a senha nova pode precisar ser mais forte.' : ''), 0, $e);
        }
        return ['texto' => $texto, 'conta' => $email, 'senha' => $operacao === 'redefinir' ? self::senhaNova($r) : null, 'campos' => Api::campos($r)];
    }

    // ---- Leitura ----

    /** @return array<string,array> endereço em minúsculas => conta */
    private function buscar(int $pedido, string $dominio): array
    {
        $contas = [];
        for ($pagina = 1; ; $pagina++) { // termina: página repetida cai na recusa de conta repetida
            $r = $this->api->get('mail/users/search.json', ['order-id' => $pedido, 'page-no' => $pagina]);
            if (!is_array($r) || !is_string($r['status'] ?? null) || strcasecmp($r['status'], 'success') !== 0) {
                throw new ApiException('A ResellerClub devolveu a lista de contas em formato inesperado.', 0);
            }
            $linhas = $r['users'] ?? null;
            // Vazio sem a mensagem não prova o fim da lista: liberaria caixa além do contratado.
            if (!is_array($linhas) || !array_is_list($linhas) || (!$linhas && ($r['message'] ?? null) !== self::SEM_CONTAS)) {
                throw new ApiException('A ResellerClub devolveu a lista de contas em formato inesperado.', 0);
            }
            if (!$linhas) { // único fim aceito: o tamanho da página não é confirmado
                ksort($contas);
                return $contas;
            }
            foreach ($linhas as $l) {
                $email = is_array($l) && is_string($l['emailAddress'] ?? null) ? strtolower(trim($l['emailAddress'])) : '';
                if (!str_ends_with($email, "@$dominio") || isset($contas[$email]) || !is_string($l['accountType'] ?? null)) {
                    throw new ApiException('A lista de contas da ResellerClub tem registro inválido, repetido ou de outro domínio.', 0);
                }
                $contas[$email] = self::conta($email, $l);
            }
        }
    }

    private static function conta(string $email, array $l): array
    {
        $situacao = is_string($l['status'] ?? null) ? strtolower($l['status']) : '';
        $caixa = strcasecmp($l['accountType'], 'FORWARD_ONLY') !== 0;
        $webmail = $l['accountSettings']['webmailUrl'] ?? '';
        [$usado, $total] = [$l['quotaUsed'] ?? null, $l['quotaLimit'] ?? null];
        return [
            'email' => $email,
            'original' => trim($l['emailAddress']),
            'caixa' => $caixa,
            'ativa' => $situacao === 'active',
            'reativavel' => !in_array($situacao, ['active', 'pending_activation', ''], true),
            'situacao' => ['active' => 'Ativa', 'suspended' => 'Suspensa', 'pending_activation' => 'Aguardando ativação'][$situacao] ?? 'Situação não reconhecida',
            'espaco' => $caixa && is_numeric($usado) && is_numeric($total) && $total > 0 ? self::tamanho((float) $usado) . ' de ' . self::tamanho((float) $total) . ' (' . round($usado / $total * 100) . '%)' : '',
            'destinos' => self::separar(is_string($l['adminForwards'] ?? null) ? $l['adminForwards'] : ''),
            'webmail' => is_string($webmail) && preg_match('~^https?://[^\s"<>]+$~i', $webmail) ? $webmail : '',
        ];
    }

    /** A documentação não informa a unidade. Os limites vistos (2097152 e 5242880) só fazem sentido em KB: 2 GB e 5 GB. */
    private static function tamanho(float $kb): string
    {
        return $kb >= 1048576 ? str_replace(',0', '', number_format($kb / 1048576, 1, ',', '.')) . ' GB' : number_format($kb / 1024, 0, ',', '.') . ' MB';
    }

    /** Tipo desconhecido conta como caixa: na dúvida, ocupa vaga. */
    private static function caixas(array $contas): int
    {
        return count(array_filter($contas, fn($c) => $c['caixa']));
    }

    // ---- Dados do formulário ----

    private static function campo(array $form, string $nome): string
    {
        $v = $form[$nome] ?? '';
        return is_string($v) && strlen($v) <= 2000 && mb_check_encoding($v, 'UTF-8') && !preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $v) ? $v
            : throw new Aviso('Há um campo inválido no formulário. Nada foi alterado.');
    }

    private static function endereco(string $nome, string $dominio): string
    {
        $nome = strtolower(trim($nome));
        $email = "$nome@$dominio";
        return preg_match('/^[a-z0-9]([a-z0-9._-]*[a-z0-9])?$/D', $nome) && filter_var($email, FILTER_VALIDATE_EMAIL) ? $email
            : throw new Aviso('Nome da conta inválido. Use só o que vem antes do @: letras sem acento, números, ponto, hífen ou sublinhado. Nada foi alterado.');
    }

    /** @return string[] */
    private static function separar(string $lista): array
    {
        return array_values(array_unique(preg_split('/[\s,;]+/', strtolower($lista), -1, PREG_SPLIT_NO_EMPTY)));
    }

    /** @return string[] */
    private static function destinos(array $form, string $email): array
    {
        $destinos = self::separar(self::campo($form, 'destinos')) ?: throw new Aviso('Informe ao menos um destino. Nada foi alterado.');
        foreach ($destinos as $d) {
            if (!filter_var($d, FILTER_VALIDATE_EMAIL)) {
                throw new Aviso('Há um destino que não é um endereço de e-mail válido. Nada foi alterado.');
            }
            if ($d === $email) {
                throw new Aviso('A conta não pode encaminhar para ela mesma. Nada foi alterado.');
            }
        }
        return $destinos;
    }

    private static function removivel(array $form, array $conta): string
    {
        $destino = strtolower(trim(self::campo($form, 'destino')));
        if (!in_array($destino, $conta['destinos'], true)) {
            throw new Aviso('Esse destino não está mais na conta. Nada foi alterado.');
        }
        if (!$conta['caixa'] && count($conta['destinos']) === 1) {
            throw new Aviso('Este é o único destino do encaminhamento. Adicione outro antes ou exclua a conta. Nada foi alterado.');
        }
        return $destino;
    }

    private static function senha(array $form): string
    {
        $senha = self::campo($form, 'senha');
        if ($senha === '') {
            throw new Aviso('Informe a senha nova. Nada foi alterado.');
        }
        return hash_equals($senha, self::campo($form, 'senha_repetida')) ? $senha : throw new Aviso('As duas senhas digitadas são diferentes. Nada foi alterado.');
    }

    private static function troca(array $form): array
    {
        $atual = self::campo($form, 'senha_atual');
        if ($atual === '') {
            throw new Aviso('Informe a senha atual. Nada foi alterado.');
        }
        return ['old-passwd' => $atual, 'new-passwd' => self::senha($form)];
    }

    /** Parâmetros de kb/answer/1037, todos obrigatórios. Nada aqui compra vaga. */
    private function nova(array $p, object $v, array $contas, array $form): array
    {
        if ($v->contas === null) {
            throw new Aviso('A quantidade de caixas contratadas não está registrada. Fale com o suporte. Nada foi alterado.');
        }
        if (self::caixas($contas) >= (int) $v->contas) {
            throw new Aviso('Todas as caixas contratadas estão em uso. Para criar outra, contrate mais caixas para este serviço ou exclua uma. Nada foi alterado.');
        }
        $dados = [];
        foreach (['notification-email' => 'email_aviso', 'first-name' => 'nome', 'last-name' => 'sobrenome'] as $param => $campo) {
            $dados[$param] = trim(self::campo($form, $campo));
            if ($dados[$param] === '') {
                throw new Aviso('Preencha nome, sobrenome e e-mail para avisos. Nada foi alterado.');
            }
        }
        if (!filter_var($dados['notification-email'], FILTER_VALIDATE_EMAIL)) {
            throw new Aviso('O e-mail para avisos não é válido. Nada foi alterado.');
        }
        $pais = $p['clientsdetails']['country'] ?? '';
        if (!is_string($pais) || !preg_match('/^[A-Z]{2}$/D', $pais)) {
            throw new Aviso('O país do seu cadastro não está preenchido. Atualize seus dados e tente de novo. Nada foi alterado.');
        }
        return $dados + ['passwd' => self::senha($form), 'country-code' => $pais, 'language-code' => 'pt_BR'];
    }

    /** Só nomes explícitos, no primeiro nível da resposta. Dois valores diferentes também não servem. */
    private static function senhaNova(mixed $r): ?string
    {
        $achadas = [];
        foreach (is_array($r) ? $r : [] as $campo => $valor) {
            if (in_array(str_replace(['-', '_'], '', strtolower((string) $campo)), self::CAMPOS_SENHA, true) && is_string($valor) && trim($valor) !== '') {
                $achadas[] = $valor;
            }
        }
        return count(array_unique($achadas)) === 1 ? $achadas[0] : null;
    }

    // ---- Uso único do formulário ----

    /** Cada página exibida recebe uma chave que vale para um envio: recarregar ou clicar duas vezes não repete a ação. */
    public static function chave(int $servico): string
    {
        $chave = bin2hex(random_bytes(16));
        $_SESSION['seixastecrc_chaves'][$servico] = array_slice([...($_SESSION['seixastecrc_chaves'][$servico] ?? []), $chave], -10);
        return $chave;
    }

    public static function usarChave(int $servico, string $chave): void
    {
        $abertas = $_SESSION['seixastecrc_chaves'][$servico] ?? [];
        if (!in_array($chave, $abertas, true)) {
            throw new Aviso('Este formulário já foi enviado ou expirou. Confira a lista antes de repetir a ação.');
        }
        $_SESSION['seixastecrc_chaves'][$servico] = array_values(array_diff($abertas, [$chave]));
    }
}
