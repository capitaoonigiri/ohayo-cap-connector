<?php
/**
 * The default text of the site's /privacidade page (DVB-745), served while the editor has not saved another one.
 * Formatting the landing understands: "## " heading, "- " list item, **bold**, a blank line between paragraphs.
 * It needs legal review before launch; keep it byte-identical to the reviewed copy.
 *
 * @package OhayoCapConnector
 */

declare(strict_types=1);

namespace OhayoCap\Settings;

defined( 'ABSPATH' ) || exit;

final class PrivacyDefault {

	public static function body(): string {
		return <<<'MD'
A Ohayo é uma marca da Capitão Onigiri. Esta página explica, sem juridiquês, quais dados este site coleta, por que, por quanto tempo e como você pode pedir para ver, corrigir ou apagar o que for seu. Ela segue a Lei Geral de Proteção de Dados (Lei 13.709/2018, LGPD).

## Quem cuida dos seus dados

A controladora dos dados é a Capitão Onigiri, dona da marca Ohayo. As compras são feitas e entregues pela loja da Capitão Onigiri, que tem a política de privacidade dela. Esta página fala só deste site da Ohayo.

## O que coletamos e por quê

- **Cadastro (#entra):** o telefone ou e-mail que você envia, para avisar de drops, rolês e trilhas. Base legal: seu consentimento, dado quando você envia o formulário.
- **Enquete da entrada ("Já conhece a Ohayo?"):** sua resposta e sua região aproximada (cidade e estado, sem o endereço IP), para sabermos quem já conhece a marca. Base legal: seu consentimento, dado quando você responde.
- **Relatórios de erro:** quando algo quebra na página, guardamos o erro, o endereço da página e o tipo de navegador, sem IP e sem dados que te identifiquem, para consertar o site. Só são enviados se você clicar em "Concordo" no aviso de privacidade.
- **Medições de desempenho:** números anônimos de velocidade da página (Vercel Speed Insights). Só com o seu "Concordo".
- **Player da trilha:** o player é do Spotify e só carrega com o seu "Concordo". Ao usá-lo, o Spotify pode coletar dados conforme a política de privacidade dele.
- **Erros do servidor:** registros técnicos dos nossos servidores (rota, horário, mensagem de erro), sem dados de quem visita. Base legal: legítimo interesse em manter o site funcionando e seguro.

Não vendemos seus dados e não usamos nada disso para anúncios.

## Cookies e armazenamento no navegador

- **Necessários:** lembrar que você já entrou no site e que já viu o aviso da loja (só nesta aba), e guardar sua escolha no aviso de privacidade (neste aparelho).
- **Enquete:** um cookie `ohayo_poll` com a sua resposta, por até 180 dias, criado só quando você responde.
- **Opcionais:** os relatórios de erro, as medições de desempenho e o player do Spotify, só depois do "Concordo".

Você pode mudar sua escolha a qualquer momento em "Privacidade e dados", no rodapé.

## Por quanto tempo guardamos

- **Cadastro:** até você pedir para sair ou até a marca deixar de enviar novidades.
- **Respostas da enquete:** enquanto forem úteis para entender o público, e apagadas a seu pedido.
- **Relatórios de erro (da página e do servidor):** até 90 dias.
- **Medições de desempenho:** pelo prazo da Vercel, sem dados que te identifiquem.

## Com quem compartilhamos

Usamos fornecedores que tratam dados em nosso nome: a hospedagem do site e do painel (WordPress), a Vercel (hospedagem e medições de desempenho) e o Spotify (player, se você concordar). As fontes de texto ficam no próprio site: nada é pedido ao Google quando você visita. Alguns desses fornecedores podem guardar dados fora do Brasil, sempre com as garantias que a LGPD exige.

## Seus direitos

Pela LGPD (art. 18), você pode pedir a qualquer momento: confirmação de que tratamos seus dados, acesso a eles, correção, anonimização ou eliminação, portabilidade, informação sobre com quem compartilhamos, e revogar o consentimento. Para isso, fale com a gente pelos canais da loja da Capitão Onigiri, dizendo o contato que você cadastrou. Respondemos em até 15 dias. Você também pode reclamar com a Autoridade Nacional de Proteção de Dados (ANPD).

## Mudanças nesta página

Se mudarmos o que coletamos, atualizamos esta página e a data no topo, e o aviso de privacidade aparece de novo para você escolher.
MD
		. "\n";
	}
}
