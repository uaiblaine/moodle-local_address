# Data of `local_address`

Files that sites download and the package of the plugin does not carry. The plugin
knows each one by its size and SHA-256 (`classes/local/ready_table.php`) and uses no other.

| File | Has | Made from |
|---|---|---|
| `br-ibge-2022.csv.gz` | 931,493 postcodes of Brazil: `country,postcode,latitude,longitude,spread` | Address register of the 2022 census (CNEFE), IBGE |

A file is never changed. A new version has another name and stays beside the old one, which
the versions of the plugin already installed still ask for.

## Brazil

**Source.** IBGE, *Censo Demográfico 2022, Cadastro Nacional de Endereços para Fins Estatísticos*,
[files by state](https://ftp.ibge.gov.br/Cadastro_Nacional_de_Enderecos_para_Fins_Estatisticos/Censo_Demografico_2022/Arquivos_CNEFE/CSV/UF/),
read on 2026-12-26. Open data of the Brazilian federal government, free to reuse with credit to the
source ([Decreto 8.777/2016](https://www.planalto.gov.br/ccivil_03/_ato2015-2018/2016/decreto/d8777.htm)).
IBGE did not make, check or endorse this table.

**What a row says.** The point is the median latitude and longitude of the addresses of the postcode, with three
decimals (about 100 metres). The spread is the distance from it, in metres, that holds 90 % of them. Of a postcode met at
fewer than 10 addresses and more than 5 km from its numeric neighbours, that distance is the spread: the point is in doubt,
and a reader that asks for 2 km or less gets none. No address and nothing about a person is in it.

**How well it locates.** 56 % of the addresses of the country are in postcodes spread over 2 km or less. The rest are
in postcodes of whole towns or districts, which say only which town. Of 14,614 buildings of OpenStreetMap in the first kind,
96 % are within 2 km of the point. The post office has some 1.6 million postcodes: the ones with no address in the census
(new streets, streets without buildings, large users, post office boxes) are not here.

**How to make it again**, in about half an hour, with DuckDB 2.0 and 6 GB of disk:

```sh
export IBGE_DIR=/tmp/ibge; mkdir -p "$IBGE_DIR"
data/ibge/fetch.sh
data/ibge/reduce.sh $(ls "$IBGE_DIR/zip" | sed 's/\.zip$//')
data/ibge/build.sh /tmp/br-ibge-2022.csv.gz
```

`build.sh` ends in an error when a postcode does not have exactly the addresses IBGE counts for it. The CSV inside the file
has the SHA-256 `d59c90a9cebc3ae5499f166b024a9dbb66e1fa04be7730912cda827cb6b8306c`; the compressed file
depends on the gzip that made it.
