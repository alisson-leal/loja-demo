# Loja Demo - Sistema de Gestão Comercial (DevZero1)

Loja de demonstração do sistema de gestão comercial da **DevZero1**: ERP + PDV para varejo de moda,
com dados **fictícios** de uma loja de moda infantil para apresentar o sistema a clientes.

Módulos: painel, usuários e perfis de acesso, auditoria, catálogo com variações por SKU, fornecedores,
estoque e inventário, frente de caixa, controle de caixa, trocas e devoluções, clientes (CRM),
marketing (campanhas, fila de WhatsApp, aniversários e agradecimento pela compra, com consentimento LGPD),
financeiro (contas a pagar, recebimentos de cartão com taxas, fluxo de caixa), relatórios gerenciais,
comissão de vendedores com fechamento mensal, etiquetas com código de barras (EAN-13 ou Code 128),
venda condicional (cliente leva para provar, com estoque reservado até o acerto), crediário próprio (carnê, com limite por cliente,
multa e juros por atraso) e importação de produtos por planilha CSV, além do estoque inicial direto na grade do produto.

Cadastro fiscal (preparação da NFC-e): dados fiscais de cada loja (CNPJ, inclusive alfanumérico, inscrição estadual,
regime, endereço com código IBGE, série e numeração), CSC e certificado digital A1 guardados criptografados, perfis fiscais
(CFOP, CSOSN/CST, PIS e COFINS), NCM, CEST e origem de cada produto, planilha fiscal para o contador e a tela
"Situação fiscal" com o que falta para emitir.

NFC-e nas vendas (ligada por loja): emissão ao finalizar a venda, CPF na nota, DANFE para bobina de 80 mm com QR Code,
nova tentativa da nota não autorizada, cancelamento junto com a venda dentro do prazo, inutilização de número e a tela
"Notas fiscais". Por enquanto o emissor é o **simulador** (`NFCE_EMISSOR=simulador`): confere a nota como a Secretaria da
Fazenda e devolve uma autorização fictícia, sem valor fiscal, só em homologação. O serviço de emissão real entra como um
novo conector, sem mudar o resto do sistema.

Segmento (`LOJA_SEGMENTO`): `infantil`, `adulto` ou `misto`. Em loja adulta somem os recursos de filhos dos clientes.

Tecnologias: PHP 8.3, Laravel 13, Livewire 4, Bootstrap 5, MySQL.

## Modo demonstração

Com `DEMO_MODE=true` no `.env`:

- `php artisan migrate --seed` gera, pelo `DemoDataSeeder`, cerca de 6 meses de operação até ontem:
  produtos, estoque, clientes, vendas, caixas, devoluções, contas, recebimentos e campanhas.
  Tudo passa pelos serviços do sistema, então estoque, caixa e financeiro fecham entre si.
- A tela de login mostra os acessos de teste (senha `DEMO_PASSWORD`, padrão `demo1234`):

| Perfil | E-mail |
|---|---|
| Administrador | `admin@lojademo.test` |
| Gerente | `gerente@lojademo.test` |
| Vendedor | `vendedora@lojademo.test` |
| Estoquista | `estoque@lojademo.test` |
| Contador | `contador@lojademo.test` |

- Os usuários de teste não podem ter senha nem dados alterados (são compartilhados pelos visitantes).
- O envio de certificado digital e de CSC fica bloqueado. A Loja Centro usa o CNPJ alfanumérico de exemplo da Receita Federal.
- Nenhum e-mail é enviado de verdade e o WhatsApp abre sem destinatário (os telefones são fictícios).
- `php artisan demo:resetar` apaga tudo e gera os dados de novo. O agendador faz isso todo dia em `DEMO_RESET_AT` (padrão 03:00).

Sem `DEMO_MODE`, o sistema se comporta como uma instalação normal: o seeder cria só o administrador de `ADMIN_EMAIL`.

### Demonstração de mercearia

Com `LOJA_SEGMENTO=mercearia`, a demonstração gera uma mercearia (Mercearia Centro e Mercearia Bairro) em vez da loja de moda:
bebidas, mercearia, limpeza e higiene com volume ou peso como variação, pão, frios e hortifrúti vendidos por quilo,
venda todos os dias (domingo meio período), pico de manhã e no fim da tarde, "conta" no crediário em uma vez e sem condicional.
Os dados ficam em `database/seeders/Demo/GroceryCatalog.php`. `DEMO_MESES` define quantos meses gerar (padrão 6).

Na VPS ela é uma segunda instalação do mesmo código, com usuário, banco e pool próprios (cerca de 100 MB de disco):

```bash
# 1. DNS: registro A do subdomínio (ex.: mercearia.devzero1.com.br) apontando para a VPS.
# 2. Usuário de sistema e código (chave de implantação própria no GitHub, só leitura):
sudo useradd --system --create-home --home-dir /var/www/demomercearia --shell /usr/sbin/nologin demomercearia
sudo -u demomercearia mkdir -p -m 700 /var/www/demomercearia/.ssh
sudo -u demomercearia ssh-keygen -t ed25519 -N "" -C "deploy-demomercearia" -f /var/www/demomercearia/.ssh/id_ed25519
sudo cat /var/www/demomercearia/.ssh/id_ed25519.pub   # cadastrar como mais uma deploy key do repositório
sudo -u demomercearia git clone git@github.com:alisson-leal/loja-demo.git /var/www/demomercearia/app
# 3. Banco, pool PHP (3 processos no máximo), Nginx e agendador:
sudo bash /var/www/demomercearia/app/deploy/preparar-vps.sh demomercearia mercearia.devzero1.com.br 3
# 4. Criar o .env e, ANTES de gerar os dados, ajustar nele: DEMO_MODE=true, LOJA_SEGMENTO=mercearia,
#    DEMO_MESES=3, DEMO_RESET_AT=03:40, STORE_NAME, STORE_TAGLINE e o plano com 2 lojas (como na demo de moda).
sudo -u demomercearia bash /var/www/demomercearia/app/deploy/configurar-env.sh mercearia.devzero1.com.br admin@lojademo.test
sudo -u demomercearia nano /var/www/demomercearia/app/.env
# 5. Gerar os dados (cerca de 3 minutos) e o certificado HTTPS:
sudo -u demomercearia bash /var/www/demomercearia/app/deploy/atualizar.sh
sudo certbot --nginx -d mercearia.devzero1.com.br
```

O restauro às 03:40 não coincide com o da loja de moda (03:00). Depois de no ar, preencher o endereço em `demos` no `config.php` do site:
o botão "Testar" passa a perguntar o tipo de loja.

## Ambiente local

As ferramentas portáteis ficam em `D:\LeleKids-Tools`. Em cada terminal novo:

```powershell
. D:\LeleKids-Tools\env.ps1
D:\LeleKids-Tools\mysql-start.ps1       # MySQL em 127.0.0.1:3307
php artisan serve --port=8010           # http://127.0.0.1:8010
```

Instalação em outra máquina:

```bash
composer install
npm install && npm run build
cp .env.example .env              # preencha o banco
php artisan key:generate
php artisan migrate --seed        # gera a loja de demonstração
```

## Testes

```powershell
php artisan test
```

Os testes usam o banco MySQL `lojademo_test` e apagam o conteúdo dele a cada execução.

## Organização

| Local | Conteúdo |
|---|---|
| `app/Services` | Regras de negócio. As telas apenas chamam estes serviços. |
| `app/Livewire` | Telas administrativas. |
| `config/loja.php` | Dados da loja, modo demonstração, catálogo de módulos e permissões, perfis padrão. |
| `database/seeders/DemoDataSeeder.php` | Gerador dos dados fictícios. |
| `deploy/` | Scripts de instalação e atualização na VPS e configuração do Nginx. |

## Publicação

Os arquivos compilados (`public/build`) ficam no repositório, então o servidor não precisa de Node.
**Antes de cada commit que mexa em `resources/`, rode `npm run build`.**
