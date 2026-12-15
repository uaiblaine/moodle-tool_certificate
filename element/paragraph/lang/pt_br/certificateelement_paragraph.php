<?php
// This file is part of the tool_certificate plugin for Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * Strings for component 'certificateelement_paragraph', language 'pt_br'.
 *
 * @package    certificateelement_paragraph
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

$string['alignjustify'] = 'Justificado';
$string['boxheight'] = 'Altura';
$string['boxheight_help'] = 'A altura da caixa onde o texto é impresso, em milímetros.

* Com "Se o texto não couber" em "Reduzir a fonte", o texto não passa da caixa enquanto couber no menor tamanho de fonte.
* "Alinhamento vertical" posiciona um texto mais curto dentro dessa altura.

**Exemplo**: 40 para um parágrafo de quatro ou cinco linhas em 12 pontos.';
$string['boxwidth'] = 'Largura';
$string['boxwidth_help'] = 'A largura da caixa onde o texto é impresso, em milímetros. As linhas quebram nessa largura.

**Exemplo**: 160 numa página A4 em paisagem, deixando as margens livres.';
$string['errorboxheight'] = 'Informe uma altura de 1 a {$a} mm, a altura da página.';
$string['errorboxwidth'] = 'Informe uma largura de 1 a {$a} mm, a largura da página.';
$string['errorlineheight'] = 'Informe uma altura de linha de {$a->min} a {$a->max}.';
$string['errorminfontsize'] = 'Informe um tamanho de {$a->min} a {$a->max}, o tamanho da fonte do elemento.';
$string['errortextlength'] = 'O texto pode ter no máximo {$a} caracteres.';
$string['errorvariables'] = 'Estas não são variáveis deste site, ou usam um formato que a variável não tem: {$a}';
$string['insertvariable'] = 'Inserir uma variável';
$string['insertvariable_help'] = 'Coloca a variável escolhida no texto, onde está o cursor. Uma variável imprime um valor da pessoa a quem o certificado se destina.

* Os campos de **Usuário** são lidos quando o PDF é gerado, como o elemento de campo de usuário os lê: um certificado regerado imprime o nome atual.
* Os valores de **Certificado** (data de emissão, data de validade, código, URL de verificação) e as datas do **Curso** são os da emissão.
* Os **Campos personalizados do certificado** (nome do curso, data de conclusão, nota) são os valores guardados quando o certificado foi emitido.

Uma data aceita um formato depois de uma barra: strftimedate, strftimedatefullshort, strftimedatefullshortwleadingzero, strftimedateshort, strftimedaydate, strftimedayshort ou strftimemonthyear.

**Exemplo**: {{issue:date|strftimedatefullshort}} imprime a data de emissão como 14/12/26.';
$string['lineheight'] = 'Altura da linha';
$string['lineheight_help'] = 'A distância entre as linhas, como múltiplo do tamanho da fonte.

* **1** deixa as linhas juntas.
* **1.25** é o espaçamento usual.
* **1.5** ou mais deixa espaço entre as linhas, para um texto curto numa caixa alta.

**Exemplo**: 1.25.';
$string['minfontsize'] = 'Menor tamanho de fonte';
$string['minfontsize_help'] = 'O tamanho, em pontos, até o qual a fonte pode diminuir para o texto caber na caixa.

* Um texto que não cabe nem nesse tamanho é impresso nesse tamanho, passando da parte de baixo da caixa.

**Exemplo**: 8, para um parágrafo de 12 pontos com nomes de curso às vezes longos.';
$string['overflow'] = 'Se o texto não couber';
$string['overflow_help'] = 'O que acontece quando o texto, com seus valores, é mais alto que a caixa.

* **Reduzir a fonte**: a fonte diminui, até o "Menor tamanho de fonte", até o texto caber.
* **Transbordar**: o texto mantém o tamanho e passa da parte de baixo da caixa.

Quando usar cada um:

* Um nome ou nome de curso de tamanho variável, numa caixa com outros elementos abaixo: **Reduzir a fonte**.
* Uma caixa no pé da página, ou um texto cujo tamanho deve igualar o resto do certificado: **Transbordar**.

**Exemplo**: "Reduzir a fonte" com "Menor tamanho de fonte" 8.';
$string['overflowshrink'] = 'Reduzir a fonte';
$string['overflowvisible'] = 'Transbordar';
$string['pluginname'] = 'Parágrafo';
$string['privacy:metadata'] = 'O elemento Parágrafo não armazena nenhum dado pessoal.';
$string['text'] = 'Texto';
$string['text_help'] = 'O texto do parágrafo, em HTML, com variáveis para os valores que o certificado imprime. Só as tags e os estilos abaixo são impressos: qualquer outra tag é removida e o texto dela é mantido.

* **Formatação**: &lt;b&gt;, &lt;strong&gt;, &lt;i&gt;, &lt;em&gt;, &lt;u&gt;, &lt;sup&gt;, &lt;sub&gt;, &lt;small&gt; e &lt;span&gt;.
* **Linhas**: &lt;p&gt; e &lt;div&gt; para um bloco, &lt;br&gt; para quebrar a linha (uma quebra de linha digitada no texto não quebra); &lt;hr&gt; vira uma quebra de linha.
* **Listas**: &lt;ul&gt; (marcadores) e &lt;ol&gt; (números), cada item em &lt;li&gt;. Numa caixa estreita demais para os recuos, os itens viram linhas que mantêm o marcador ou o número.
* **Tabelas**: &lt;table&gt;, &lt;tr&gt;, &lt;th&gt; e &lt;td&gt;. Uma tabela pode ter border="1" e cellpadding (ou um padding de célula em px, até 40); uma célula pode ter colspan (até 20 colunas) e uma largura em porcentagem, lida também de &lt;col&gt;. Não são mantidos: a mescla de linhas (rowspan; as células abaixo ficam vazias), cabeçalhos e rodapés repetidos em cada página, e uma tabela dentro de uma célula ou de uma lista (as células viram linhas).
* **Títulos e outros blocos**: &lt;h1&gt; a &lt;h6&gt;, &lt;blockquote&gt;, &lt;pre&gt;, &lt;address&gt;, &lt;section&gt;, &lt;figure&gt; e semelhantes ficam numa linha própria, mas sem a aparência: sem tamanho de título, margem ou recuo. Para um título, defina o tamanho e o peso em um estilo. Em &lt;dl&gt;, cada &lt;dt&gt; e &lt;dd&gt; é uma linha.
* **Estilos**: o atributo style pode definir color (um nome, #rgb, #rrggbb ou rgb()), font-weight, font-style, text-decoration, text-align, text-transform, line-height (0.5 ou mais) e um font-size relativo de 25% a 500% (120% ou 1.2em; dentro de outra tag com tamanho, só o de fora vale). Qualquer outra propriedade (background, font-family, um tamanho em pt ou px) é removida.
* **Removidos com o conteúdo**: imagens, scripts, estilos, formulários, mídia, SVG e objetos incorporados. Um link mantém o texto, sem o link.
* **Variáveis**: {{grupo:nome}}, como {{user:fullname}}, escolhidas em "Inserir uma variável". Cada uma imprime o valor da pessoa a quem o certificado se destina, seja quem ou o que for que o emita.

**Exemplo**: &lt;p style="font-size: 150%; font-weight: bold"&gt;Certificado de conclusão&lt;/p&gt;A escola certifica que&lt;br&gt;&lt;b&gt;{{user:fullname}}&lt;/b&gt;&lt;br&gt;concluiu o curso {{field:coursefullname}} em {{field:coursecompletiondate}}.

O texto é ajustado à caixa: quando não cabe, "Se o texto não couber" decide se a fonte diminui ou se o texto é impresso além da caixa.';
$string['textalign'] = 'Alinhamento das linhas';
$string['textalign_help'] = 'Como as linhas ficam na largura da caixa. Já o "Alinhamento do texto" decide qual ponto da caixa a "Posição X" indica.

* **Esquerda**, **Centro** e **Direita** alinham todas as linhas a esse lado.
* **Justificado** estica todas as linhas, menos a última, até a largura inteira.

**Exemplo**: "Centro" para o corpo de um certificado.';
$string['valign'] = 'Alinhamento vertical';
$string['valign_help'] = 'Onde um texto mais curto que a caixa fica na altura dela.

* **Topo**: no alto da caixa.
* **Meio**: centralizado na caixa.
* **Base**: na parte de baixo da caixa.

**Exemplo**: "Meio" para um parágrafo entre um título e as assinaturas.';
$string['valignbottom'] = 'Base';
$string['valignmiddle'] = 'Meio';
$string['valigntop'] = 'Topo';
