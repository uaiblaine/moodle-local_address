<?php
// This file is part of Moodle - http://moodle.org/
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
 * Brazilian Portuguese strings.
 *
 * @package    local_address
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

$string['address:usedistance'] = 'Usar a distância até um endereço sem poder lê-lo';
$string['browserkey'] = 'Chave do navegador';
$string['browserkey_desc'] = 'A chave do Google Maps usada pela caixa de busca. O navegador de quem abre o formulário a recebe, então restrinja-a no Google Cloud: ao endereço deste site, à Maps JavaScript API e à Places API (New), e a uma cota diária. Sem ela, a caixa de busca não é oferecida.';
$string['clearcoordinates'] = 'Limpar as coordenadas';
$string['complement'] = 'Complemento';
$string['consentgoogle'] = 'O endereço da busca é enviado ao Google.';
$string['consentremove'] = 'Você pode remover a localização quando quiser.';
$string['defaultcountry'] = 'País padrão';
$string['defaultcountry_desc'] = 'O país de um endereço que não diz o seu, quando o campo também não tem país. Os endereços novos começam com ele.';
$string['defaultcountrynone'] = 'Nenhum';
$string['deletepostcodesconfirm'] = 'Excluir os CEPs de {$a->country} importados de {$a->source}? Os endereços que eles localizam ficarão sem localização até que outra tabela seja importada.';
$string['deletepostcodeslabel'] = 'Excluir {$a->source} de {$a->country}';
$string['district'] = 'Bairro';
$string['downloadqueued'] = 'A tabela será baixada e importada em segundo plano, normalmente em poucos minutos.';
$string['downloadtable'] = 'Baixar e importar';
$string['downloadtableagain'] = 'Baixar de novo';
$string['downloadtableagainlabel'] = 'Baixar de novo {$a->source} de {$a->country}';
$string['downloadtablelabel'] = 'Baixar e importar {$a->source} de {$a->country}';
$string['errorcoordinates'] = 'Digite uma latitude de -90 a 90 e uma longitude de -180 a 180, ou deixe as duas em branco.';
$string['errorcoordinatesalone'] = 'Digite também o endereço destas coordenadas.';
$string['errordownloadbusy'] = 'O GitHub recusou o download por enquanto. Ele faz isso depois de muitos pedidos do mesmo endereço, e um proxy no caminho também pode fazer.';
$string['errordownloaddamaged'] = 'O que foi baixado não é o arquivo que este plugin espera, por isso não foi usado. Um proxy ou um filtro no caminho pode tê-lo alterado.';
$string['errordownloadimport'] = 'O arquivo foi baixado, mas não pôde ser importado. O log da tarefa diz o motivo.';
$string['errordownloadmissing'] = 'O arquivo não foi encontrado no endereço. Uma versão mais nova deste plugin pode ter outro.';
$string['errordownloadunreachable'] = 'Este servidor não conseguiu obter o arquivo do GitHub: não houve resposta ou o download não terminou. A causa pode ser um firewall, um proxy, a lista de endereços bloqueados deste site, uma conexão lenta ou um diretório temporário cheio.';
$string['errorimportbroken'] = 'O arquivo está cortado ou danificado, por isso a importação parou. Nenhum CEP foi removido. Baixe o arquivo de novo e repita a importação.';
$string['errorimportdisk'] = 'O arquivo não coube no diretório temporário do servidor, por isso a importação parou. Nenhum CEP foi removido.';
$string['errorimportoptions'] = 'O país, a fonte ou o formato da importação não é válido.';
$string['errorpartmissing'] = '{$a}: falta preencher';
$string['errorpostcode'] = 'Este CEP não existe.';
$string['errorrefreshunfinished'] = 'O Google não respondeu sobre todos os endereços. A tarefa tentará de novo com os que faltam.';
$string['errorstate'] = 'Este estado não existe.';
$string['errorstatepostcode'] = 'Este CEP é de outro estado.';
$string['eventpostcodesdeleted'] = 'Tabela de CEPs excluída';
$string['eventpostcodesimported'] = 'Tabela de CEPs importada';
$string['google'] = 'Localizar endereços com o Google Maps';
$string['google_desc'] = 'Permite que as pessoas busquem o próprio endereço no Google Maps e guardem onde ele fica. Vem desligado até você ligar.<ul><li>O script do Google só é carregado depois que a pessoa aperta o botão de busca, e a localização só é guardada se ela concordar. Ela pode removê-la quando quiser.</li><li>O Google permite guardar as coordenadas por 30 dias. A biblioteca as apaga com 29 e mantém apenas o identificador do lugar, com o qual é possível pedi-las de novo.</li><li>Desligado, nenhuma localização nova vem do Google, e as já guardadas vencem.</li><li>O Google não permite este uso em um serviço dirigido a crianças.</li></ul>Os termos de uso do seu site precisam dizer que ele usa o Google Maps. Texto pronto para colar:<blockquote>Este site inclui recursos e conteúdo do Google Maps. O uso deles está sujeito às versões vigentes dos <a href="https://maps.google.com/help/terms_maps.html">Termos de Serviço Adicionais do Google Maps/Google Earth</a> e da <a href="https://www.google.com/policies/privacy/">Política de Privacidade do Google</a>.</blockquote>';
$string['googleheading'] = 'Google Maps';
$string['googleheading_desc'] = 'Opcional e pago pelo uso, na sua própria conta do Google Cloud. Sem ele, os endereços são localizados pelas tabelas de CEPs que você importar.';
$string['importformat'] = 'Formato';
$string['importformat_help'] = 'Como o arquivo está escrito.

* **Tabela**: um arquivo CSV cuja primeira linha é country,postcode,latitude,longitude,spread. O separador é vírgula ou ponto e vírgula. O espalhamento (spread) diz a que distância do ponto, em metros, um endereço do CEP pode estar: a distância que reúne 90 % deles, ou uma maior quando quem fez a tabela desconfia do ponto, como em um CEP visto em poucos endereços e longe dos CEPs de número parecido. 0 quando não se sabe.
* **GeoNames**: o arquivo de códigos postais de um país, como baixado do GeoNames e descompactado.

Quando usar cada um:

* Você tem um arquivo preparado a partir de um cadastro nacional, com o espalhamento de cada CEP: **Tabela**.
* Não existe um arquivo assim para o seu país: **GeoNames**, que cobre cerca de 120 países e exige crédito ao GeoNames.

**Exemplo**: BR,01310-200,-23.561,-46.656,300 é uma linha de tabela.';
$string['importformatgeonames'] = 'GeoNames';
$string['importformattable'] = 'Tabela';
$string['importpostcodes'] = 'Importar CEPs';
$string['importqueued'] = 'O arquivo será importado em segundo plano. Ao terminar, a tabela aparece nesta página; as linhas deixadas de fora são contadas no log da tarefa.';
$string['importsource'] = 'Fonte';
$string['importsource_help'] = 'Como chamar estes dados, com até 50 caracteres.

* Importar de novo com o mesmo nome substitui o que esse nome tinha para o país.
* Um CEP que outra fonte também tem fica com o lugar dado pela última importação.

**Exemplo**: IBGE 2022.';
$string['importswaiting'] = 'Arquivos aguardando importação: {$a}';
$string['latitude'] = 'Latitude';
$string['locatedbuilding'] = 'Localizado no endereço exato.';
$string['locatedcity'] = 'Só a cidade foi encontrada.';
$string['locatedcity_text'] = 'Isso não basta para medir uma distância. Confira a rua, o número e o CEP.';
$string['locatedmanual'] = 'Localizado pelas coordenadas.';
$string['locatedpostcode'] = 'Localizado na região do CEP.';
$string['locatedstreet'] = 'Localizado na rua.';
$string['longitude'] = 'Longitude';
$string['manualdownload'] = 'Baixe o arquivo com o seu navegador';
$string['manualheading'] = 'Quando este servidor não consegue baixar';
$string['manualimport'] = 'Importe-o no formulário desta página, com estes valores. País: {$a->country}. Formato: {$a->format}. Fonte: {$a->source}.';
$string['maxspread'] = 'Maior espalhamento';
$string['maxspread_desc'] = 'A que distância, em metros, os endereços de um CEP podem estar uns dos outros para que o CEP diga onde fica um deles. Acima disso só se conhece a cidade, e nenhuma distância é medida. Um número maior localiza mais pessoas, com menos exatidão. Exemplo: com 2000, o CEP de uma rua conta e o CEP único de uma cidade inteira não.';
$string['nopostcodetables'] = 'Nenhuma tabela de CEPs foi importada ainda.';
$string['noticeavenue'] = 'Só a rua foi encontrada.';
$string['noticeavenue_text'] = 'Digite o número para que a distância fique certa.';
$string['noticecomplement'] = 'O complemento fica só no Moodle.';
$string['noticedistance'] = 'A localização é usada para medir distâncias, por exemplo para sugerir um grupo perto de você.';
$string['noticedropped'] = 'O endereço mudou, por isso a localização foi removida.';
$string['noticefilled'] = 'Preenchido pelo CEP.';
$string['noticefilled_distance'] = 'A distância é medida a partir da região do CEP.';
$string['noticefilled_text'] = 'Nada foi enviado ao Google.';
$string['noticelookupfailed'] = 'Não foi possível consultar o CEP agora.';
$string['noticemoved'] = 'O endereço mudou. Confira se as coordenadas são deste endereço.';
$string['noticenopostcode'] = 'Este CEP não foi encontrado.';
$string['noticenotlocated'] = 'Ainda não localizado.';
$string['noticenumber'] = 'Busque de novo para localizar o número.';
$string['noticeremoved'] = 'Localização removida.';
$string['noticerestored'] = 'Ao salvar, este endereço poderá ser localizado de novo pelo CEP.';
$string['noticetype'] = 'Digite o endereço.';
$string['noticeunavailable'] = 'A busca não está disponível agora.';
$string['number'] = 'Número';
$string['optional'] = '(opcional)';
$string['pluginname'] = 'Biblioteca de endereços';
$string['postcode'] = 'CEP';
$string['postcodes'] = 'CEPs';
$string['postcodesdeleted'] = 'CEPs excluídos: {$a}';
$string['postcodetables'] = 'Tabelas de CEPs';
$string['postcodetables_desc'] = 'Onde fica cada CEP, a partir de dados abertos. Um endereço sem localização própria é localizado pelo seu CEP, sem consultar nenhum serviço externo.';
$string['privacy:metadata:core_files'] = 'O arquivo de CEPs que um administrador enviou espera entre os arquivos do plugin, com o nome de quem o enviou, até ser importado.';
$string['privacy:metadata:google'] = 'Quando uma pessoa busca o seu endereço com o Google Maps, o navegador dela envia ao Google o que ela digita. Mais tarde o site pode perguntar de novo ao Google onde fica o lugar escolhido.';
$string['privacy:metadata:google:placeid'] = 'O identificador que o Google deu ao lugar escolhido, enviado pelo site para renovar a localização.';
$string['privacy:metadata:google:search'] = 'O que a pessoa digita na caixa de busca, enviado pelo navegador dela.';
$string['privacy:metadata:local_address_location'] = 'As partes de cada endereço guardado e onde ele fica.';
$string['privacy:metadata:local_address_location:accuracy'] = 'O quanto a localização é exata: prédio, rua, CEP ou cidade.';
$string['privacy:metadata:local_address_location:country'] = 'O país do endereço.';
$string['privacy:metadata:local_address_location:latitude'] = 'A latitude, com precisão de cerca de 110 metros.';
$string['privacy:metadata:local_address_location:longitude'] = 'A longitude, com precisão de cerca de 110 metros.';
$string['privacy:metadata:local_address_location:partsjson'] = 'O endereço em partes: país, CEP, estado, cidade, bairro, rua, número e complemento.';
$string['privacy:metadata:local_address_location:placeid'] = 'O identificador que o Google deu ao lugar escolhido.';
$string['privacy:metadata:local_address_location:postcode'] = 'O CEP do endereço.';
$string['privacy:metadata:local_address_location:provider'] = 'De onde veio a localização, ou que a pessoa a removeu.';
$string['privacy:metadata:local_address_location:state'] = 'O estado do endereço.';
$string['privacy:metadata:local_address_location:texthash'] = 'Um resumo criptográfico do endereço guardado, para saber quando ele mudou.';
$string['privacy:metadata:local_address_location:timeconsent'] = 'Quando a pessoa concordou em guardar a localização.';
$string['privacy:metadata:local_address_location:timeexpires'] = 'Quando as coordenadas são apagadas.';
$string['privacy:metadata:local_address_location:timelocated'] = 'Quando o endereço foi localizado.';
$string['privacy:metadata:local_address_location:timemodified'] = 'Quando o registro foi alterado pela última vez.';
$string['privacy:metadata:local_address_location:timeplace'] = 'Quando o Google confirmou o identificador do lugar pela última vez.';
$string['privacy:metadata:local_address_location:userid'] = 'A pessoa dona do endereço.';
$string['privacy:metadata:viacep'] = 'Quando uma pessoa digita um CEP, o navegador dela pergunta ao ViaCEP a rua, o bairro, a cidade e o estado.';
$string['privacy:metadata:viacep:postcode'] = 'O CEP.';
$string['readycurrent'] = 'Este site usa esta tabela.';
$string['readyfailed'] = '{$a->reason} Última tentativa: {$a->time}. Nenhuma outra está prevista. Tente de novo mais tarde ou importe o arquivo manualmente.';
$string['readyold'] = 'Este site usa uma versão anterior desta tabela. A nova é baixada sozinha em até um dia.';
$string['readyoldfailed'] = '{$a->reason} Última tentativa: {$a->time}. Este site usa uma versão anterior da tabela e tenta de novo em até um dia.';
$string['readyretry'] = '{$a->reason} Última tentativa: {$a->time}. Próxima tentativa: {$a->next}.';
$string['readytablebr'] = 'Feita a partir do cadastro de endereços do Censo 2022 do IBGE.';
$string['readytables'] = 'Tabelas prontas';
$string['readytables_desc'] = 'Tabelas feitas para este plugin a partir de dados abertos. O servidor baixa o arquivo do GitHub, ou do jsDelivr quando o GitHub não o entrega, e confere se é o arquivo certo. O pedido não diz qual site o faz. Uma tabela pronta substitui o que o site tem com o mesmo nome.';
$string['readytablesize'] = '{$a->postcodes} CEPs, {$a->size}.';
$string['readywaiting'] = 'Aguardando para ser baixada e importada. O cron do site faz isso, normalmente em poucos minutos.';
$string['refreshlimit'] = 'Consultas por mês';
$string['refreshlimit_desc'] = 'Quantas vezes por mês o servidor pode perguntar ao Google onde fica um lugar, para renovar as localizações vencidas. Cada lugar conta como uma consulta. Ao atingir o número, as renovações esperam o mês seguinte; 0 as interrompe. As buscas feitas pelas pessoas no formulário não são contadas aqui: limite-as no Google Cloud. Exemplo: com 10000, um site com 2.000 pessoas localizadas pode renovar todas cinco vezes por mês.';
$string['removelocation'] = 'Remover localização';
$string['restorelocation'] = 'Usar novamente';
$string['searchaddress'] = 'Buscar o endereço';
$string['searchagain'] = 'Buscar de novo';
$string['searchgoogle'] = 'Buscar com o Google Maps';
$string['searchnone'] = 'Nenhum endereço encontrado.';
$string['searchresults'] = 'Endereços encontrados: {$a}';
$string['searchtext'] = 'Buscar "{$a}" com o Google Maps';
$string['serverkey'] = 'Chave do servidor';
$string['serverkey_desc'] = 'A chave do Google Maps que o servidor usa para renovar as localizações vencidas. Restrinja-a no Google Cloud ao endereço IP deste servidor e à Geocoding API. Sem ela, uma localização vencida espera que a pessoa busque de novo.';
$string['settingspage'] = 'Configurações da biblioteca de endereços';
$string['state'] = 'Estado';
$string['street'] = 'Rua';
$string['taskdownloadpostcodes'] = 'Baixar uma tabela de CEPs';
$string['taskexpirelocations'] = 'Apagar as localizações vencidas';
$string['taskimportpostcodes'] = 'Importar uma tabela de CEPs';
$string['taskrefreshlocations'] = 'Renovar localizações com o Google';
$string['taskupdatepostcodes'] = 'Manter atualizadas as tabelas de CEPs baixadas';
$string['timeimported'] = 'Importada em';
$string['typeaddress'] = 'Digitar o endereço';
$string['typecoordinates'] = 'Digitar as coordenadas';
$string['typepostcode'] = 'Digitar o CEP';
$string['viacep'] = 'Preencher endereços brasileiros a partir do CEP';
$string['viacep_desc'] = 'Depois que a pessoa digita um CEP, o navegador dela pergunta ao ViaCEP, um serviço público e gratuito, a rua, o bairro, a cidade e o estado. Só o CEP é enviado, e nunca ao salvar o formulário. Desligado, ou quando o ViaCEP não responde, a pessoa digita o endereço.';
