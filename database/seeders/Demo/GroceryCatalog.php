<?php

namespace Database\Seeders\Demo;

/**
 * Dados FICTÍCIOS da demonstração de mercearia (LOJA_SEGMENTO=mercearia).
 * Marcas e fornecedores são inventados; os códigos de barras são internos
 * (prefixo 2), para não coincidirem com produtos reais. NCM e perfis fiscais
 * são exemplos: em loja real, quem define é o contador.
 */
final class GroceryCatalog
{
    /** Perfis fiscais de exemplo (Simples Nacional): chave => [nome, CFOP, CSOSN, observação]. */
    public const PROFILES = [
        'revenda' => ['Revenda - Simples Nacional', '5102', '102', 'Exemplo da demonstração: confirme com o contador.'],
        'st' => ['Bebidas e itens com substituição tributária', '5405', '500', 'Cervejas, refrigerantes e outros com ICMS retido antes.'],
        'hortifruti' => ['Hortifrúti in natura', '5102', '400', 'Frutas e verduras frescas. Confirme a isenção com o contador.'],
    ];

    /**
     * [nome, categoria, marca, preço, NCM (null = falta classificar), perfil, popularidade, variações]
     * Variações: [atributo, [[valor, preço], ...]] ou null.
     */
    public const PRODUCTS = [
        // Bebidas
        ['Cerveja Pilsen Lata 350 ml', 'Bebidas', 'Gelada Norte', 4.49, '22030000', 'st', 9, null],
        ['Cerveja Puro Malte Long Neck 330 ml', 'Bebidas', 'Gelada Norte', 7.90, '22030000', 'st', 5, null],
        ['Refrigerante Cola', 'Bebidas', 'Fonte Clara', 0, '22021000', 'st', 7, ['Volume', [['350 ml', 4.99], ['2 L', 10.99]]]],
        ['Refrigerante Guaraná', 'Bebidas', 'Fonte Clara', 0, '22021000', 'st', 6, ['Volume', [['350 ml', 4.49], ['2 L', 9.49]]]],
        ['Água Mineral sem Gás', 'Bebidas', 'Fonte Clara', 0, '22011000', 'revenda', 6, ['Volume', [['500 ml', 2.50], ['1,5 L', 4.50]]]],
        ['Suco de Caju 1 L', 'Bebidas', 'Pomar do Sertão', 8.90, '20098990', 'revenda', 3, null],
        ['Energético 473 ml', 'Bebidas', 'Gelada Norte', 9.90, '22029900', 'st', 2, null],
        ['Cachaça Artesanal 700 ml', 'Bebidas', 'Engenho Velho', 29.90, '22084000', 'st', 1, null],
        ['Gelo em Cubos 5 kg', 'Bebidas', 'Gelo Polar', 12.00, null, 'revenda', 3, null],
        // Mercearia
        ['Arroz Branco Tipo 1', 'Mercearia', 'Bom Grão', 0, '10063021', 'revenda', 6, ['Peso', [['1 kg', 6.49], ['5 kg', 28.90]]]],
        ['Feijão Carioca 1 kg', 'Mercearia', 'Bom Grão', 8.99, '07133399', 'revenda', 6, null],
        ['Açúcar Cristal 1 kg', 'Mercearia', 'Doce Vale', 4.79, '17019900', 'revenda', 5, null],
        ['Café Torrado e Moído 500 g', 'Mercearia', 'Serra Café', 21.90, '09012100', 'revenda', 5, null],
        ['Óleo de Soja 900 ml', 'Mercearia', 'Campo Dourado', 7.49, '15079011', 'revenda', 5, null],
        ['Macarrão Espaguete 500 g', 'Mercearia', 'Nonna Mia', 4.29, '19021900', 'revenda', 4, null],
        ['Farinha de Mandioca 1 kg', 'Mercearia', 'Bom Grão', 7.90, '11062000', 'revenda', 3, null],
        ['Leite UHT Integral 1 L', 'Mercearia', 'Vale Verde', 5.49, '04012010', 'revenda', 7, null],
        ['Biscoito Recheado 130 g', 'Mercearia', 'Nonna Mia', 3.49, '19053100', 'revenda', 4, null],
        ['Molho de Tomate 340 g', 'Mercearia', 'Pomar do Sertão', 2.79, '21032010', 'revenda', 3, null],
        ['Sal Refinado 1 kg', 'Mercearia', 'Doce Vale', 2.99, '25010020', 'revenda', 2, null],
        // Frios e laticínios
        ['Manteiga com Sal 200 g', 'Frios e laticínios', 'Vale Verde', 12.90, '04051000', 'revenda', 3, null],
        ['Iogurte Natural 170 g', 'Frios e laticínios', 'Vale Verde', 3.99, '04032000', 'revenda', 3, null],
        ['Ovos Brancos (bandeja com 12)', 'Frios e laticínios', 'Granja Boa Vista', 11.90, '04072100', 'hortifruti', 5, null],
        // Padaria
        ['Pão de Forma 500 g', 'Padaria', 'Forno Bom', 8.99, '19059010', 'revenda', 4, null],
        ['Bolo de Milho (fatia)', 'Padaria', 'Forno Bom', 6.50, null, 'revenda', 3, null],
        // Limpeza
        ['Detergente Líquido 500 ml', 'Limpeza', 'Brilho Já', 2.49, '34022000', 'revenda', 4, null],
        ['Sabão em Pó 1 kg', 'Limpeza', 'Brilho Já', 14.90, '34022000', 'revenda', 3, null],
        ['Água Sanitária 1 L', 'Limpeza', 'Brilho Já', 4.99, '28289011', 'revenda', 3, null],
        ['Papel Higiênico (12 rolos)', 'Limpeza', 'Macio Lar', 21.90, '48181000', 'revenda', 3, null],
        // Higiene
        ['Sabonete 85 g', 'Higiene', 'Macio Lar', 2.29, '34011190', 'revenda', 3, null],
        ['Creme Dental 90 g', 'Higiene', 'Sorriso Leve', 4.99, '33061000', 'revenda', 3, null],
        // Petiscos e churrasco
        ['Amendoim Torrado 150 g', 'Petiscos e churrasco', 'Gelada Norte', 6.90, '20081100', 'revenda', 4, null],
        ['Batata Chips 90 g', 'Petiscos e churrasco', 'Crocante', 7.90, '20052000', 'revenda', 4, null],
        ['Carvão Vegetal 3 kg', 'Petiscos e churrasco', 'Brasa Viva', 18.90, null, 'revenda', 2, null],
    ];

    /** Vendidos por quilo: [nome, categoria, preço/kg, custo/kg, NCM, perfil, estoque inicial (g), porções vendidas (g)] */
    public const BY_WEIGHT = [
        ['Pão Francês', 'Padaria', '16.90', '7.90', '19059090', 'revenda', 30000, [250, 300, 400, 500, 600, 1000]],
        ['Queijo Muçarela Fatiado', 'Frios e laticínios', '46.90', '29.00', '04061010', 'revenda', 15000, [150, 200, 250, 300, 500]],
        ['Presunto Cozido Fatiado', 'Frios e laticínios', '34.90', '21.00', '16024900', 'revenda', 12000, [150, 200, 300, 500]],
        ['Queijo Coalho', 'Frios e laticínios', '49.90', '30.00', '04069090', 'revenda', 10000, [300, 400, 500, 800]],
        ['Banana Prata', 'Hortifrúti', '6.99', '3.20', '08039000', 'hortifruti', 40000, [600, 800, 1000, 1200, 1500]],
        ['Tomate', 'Hortifrúti', '8.49', '4.10', '07020000', 'hortifruti', 25000, [300, 500, 700, 1000]],
        ['Cebola', 'Hortifrúti', '5.99', '2.80', '07031019', 'hortifruti', 25000, [300, 500, 800, 1000]],
        ['Batata Inglesa', 'Hortifrúti', '6.49', '3.00', '07019000', 'hortifruti', 30000, [500, 800, 1000, 1500, 2000]],
    ];

    public const SUPPLIERS = [
        'Gelada Norte' => 'Distribuidora de Bebidas Gelada Norte Ltda',
        'Fonte Clara' => 'Fonte Clara Bebidas Ltda',
        'Pomar do Sertão' => 'Pomar do Sertão Alimentos Ltda',
        'Engenho Velho' => 'Engenho Velho Destilaria',
        'Gelo Polar' => 'Gelo Polar Indústria de Gelo',
        'Bom Grão' => 'Atacado Bom Grão Ltda',
        'Doce Vale' => 'Atacado Bom Grão Ltda',
        'Serra Café' => 'Torrefação Serra Café',
        'Campo Dourado' => 'Atacado Bom Grão Ltda',
        'Nonna Mia' => 'Atacado Bom Grão Ltda',
        'Vale Verde' => 'Laticínios Vale Verde',
        'Granja Boa Vista' => 'Granja Boa Vista',
        'Forno Bom' => 'Panificadora Forno Bom',
        'Brilho Já' => 'Distribuidora Lar Limpo',
        'Macio Lar' => 'Distribuidora Lar Limpo',
        'Sorriso Leve' => 'Distribuidora Lar Limpo',
        'Crocante' => 'Atacado Bom Grão Ltda',
        'Brasa Viva' => 'Brasa Viva Carvoaria',
        // Fornecedor dos itens por quilo (padaria, frios e hortifrúti).
        '_granel' => 'Ceasa e Frios Teresina Ltda',
    ];

    /** Lojas: [nome, código, endereço] da principal e da filial. */
    public const STORES = [
        ['Mercearia Centro', 'CENTRO', 'Rua das Flores, 100 - Centro'],
        ['Mercearia Bairro', 'BAIRRO', 'Av. Demonstração, 500 - Jóquei'],
    ];

    public const LEGAL_NAME = 'Mercearia Demo Comércio de Alimentos Ltda';

    public const CANCEL_REASONS = ['Cliente desistiu da compra', 'Venda lançada em duplicidade', 'Produto passado errado no caixa'];

    public const RETURN_REASONS = ['Produto vencido', 'Embalagem danificada'];

    public const DAMAGE_REASONS = ['Produto vencido', 'Embalagem avariada', 'Garrafa quebrada'];
}
