#!/bin/bash
# fetch.sh: the address register of the 2022 census (CNEFE) from IBGE: 27 files, 3.9 GB, two at a time, resumed when they
# break off and tested whole; and the counts by postcode that build.sh compares the result with.
me=$(cd "$(dirname "$0")" && pwd)/$(basename "$0")
cd "${IBGE_DIR:?set it to an empty folder with 6 GB free}" || exit 1
export IBGE_DIR=$PWD
base=https://ftp.ibge.gov.br/Cadastro_Nacional_de_Enderecos_para_Fins_Estatisticos/Censo_Demografico_2022
if [ -n "$1" ]; then
  for _ in 1 2 3 4 5 6; do
    curl -sSf -C - --retry 3 --retry-delay 5 --speed-limit 1000 --speed-time 60 -o "zip/$1.zip" "$base/Arquivos_CNEFE/CSV/UF/$1.zip"
    unzip -tqq "zip/$1.zip" 2>/dev/null && exit 0
    sleep 5
  done
  echo "$1 FAILED: delete zip/$1.zip and run this again"
  exit 1
fi
mkdir -p zip
curl -sSf --retry 3 -o aggregates.zip "$base/Agregados_por_CEP/Agregados_por_CEP_CNEFE_Censo_2022.zip" && unzip -p aggregates.zip > aggregates.csv || exit 1
printf '%s\n' 11_RO 12_AC 13_AM 14_RR 15_PA 16_AP 17_TO 21_MA 22_PI 23_CE 24_RN 25_PB 26_PE 27_AL 28_SE 29_BA 31_MG 32_ES 33_RJ \
  35_SP 41_PR 42_SC 43_RS 50_MS 51_MT 52_GO 53_DF | xargs -P 2 -n 1 "$me"
