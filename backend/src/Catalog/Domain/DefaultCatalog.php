<?php

declare(strict_types=1);

namespace OdontoApp\Catalog\Domain;

/**
 * The groups and procedures a new clinic starts with (RN-CAT-011, D-086): the
 * list of the PRD-005 annex, approved by the product owner, without prices and
 * without an internal code; the TUSS code comes from the legacy. Generated
 * from docs/prd/PRD-005-anexo-lista-padrao.md: change both together.
 */
final class DefaultCatalog
{
    /**
     * Group name => procedures, each [name, TUSS code or null], in the order of the annex.
     *
     * @return array<string, list<array{0: string, 1: string|null}>>
     */
    public static function groups(): array
    {
        return [
            'Consulta e diagnóstico' => [
                ['Consulta odontológica inicial', '81000065'],
                ['Consulta odontológica de urgência', '81000049'],
                ['Consulta em estomatologia', '22800115'],
                ['Diagnóstico e planejamento para tratamento odontológico', '81000189'],
                ['Diagnóstico por meio de enceramento', '81000243'],
                ['Diagnóstico por meio de procedimentos laboratoriais', '81000260'],
                ['Diagnóstico e tratamento de halitose', '81000219'],
                ['Condicionamento em odontologia', '81000014'],
                ['Modelos ortodônticos', '81000308'],
                ['Fotografia', '81000278'],
            ],
            'Prevenção' => [
                ['Profilaxia', '84000198'],
                ['Controle de biofilme', '84000163'],
                ['Atividade educativa em saúde bucal', '84000139'],
                ['Raspagem com ultrassom e profilaxia', null],
            ],
            'Radiologia' => [
                ['Levantamento radiográfico', '81000294'],
                ['Radiografia interproximal (bite-wing)', '81000375'],
                ['Radiografia periapical', '81000421'],
            ],
            'Dentística' => [
                ['Restauração de amálgama – 1 face', '85100099'],
                ['Restauração de amálgama – 2 faces', '85100102'],
                ['Restauração de amálgama – 3 faces', '85100110'],
                ['Restauração de amálgama – 4 faces', '85100129'],
                ['Reparo de restauração de amálgama', null],
                ['Restauração em resina fotopolimerizável – 1 face', '85100196'],
                ['Restauração em resina fotopolimerizável – 2 faces', '85100200'],
                ['Restauração em resina fotopolimerizável – 3 faces', '85100218'],
                ['Restauração em resina fotopolimerizável – 4 faces', '85100226'],
                ['Faceta direta em resina fotopolimerizável', null],
                ['Faceta em resina (técnica da matriz transparente)', null],
                ['Clareamento caseiro', null],
                ['Clareamento de consultório com LED', null],
                ['Moldeira para clareamento', null],
                ['Gel de manutenção do clareamento, com acompanhamento', null],
            ],
            'Endodontia' => [
                ['Tratamento endodôntico unirradicular', '85200166'],
                ['Tratamento endodôntico birradicular', '85200140'],
                ['Tratamento endodôntico multirradicular', '85200158'],
                ['Retratamento endodôntico unirradicular', '85200115'],
                ['Retratamento endodôntico birradicular', '85200093'],
                ['Retratamento endodôntico multirradicular', '85200107'],
                ['Remoção de núcleo intrarradicular', '85200077'],
                ['Remoção de material obturador intracanal para retratamento', '85200069'],
                ['Curativo de demora em endodontia', '85100056'],
                ['Tratamento de perfuração radicular', null],
                ['Apicectomia de dente anterior', null],
                ['Apicectomia de dente posterior', null],
                ['Clareamento de dente desvitalizado (por sessão)', '85200018'],
            ],
            'Periodontia' => [
                ['Raspagem supragengival', '85300047'],
                ['Raspagem subgengival (por segmento)', '85300039'],
                ['Raspagem e alisamento radicular a campo aberto (por segmento)', null],
                ['Tratamento de periodontite moderada', '90015134'],
                ['Tratamento de periodontite avançada (mecânico e químico)', '90015150'],
                ['Terapia periodontal completa', null],
                ['Manutenção periodontal', '90015169'],
                ['Tratamento de pericoronarite', '85300080'],
                ['Gengivectomia (por dente)', '82000921'],
                ['Gengivectomia (por segmento)', null],
                ['Aumento de coroa clínica', '82000212'],
                ['Enxerto gengival livre', '82000662'],
                ['Enxerto de tecido conjuntivo', null],
            ],
            'Cirurgia' => [
                ['Exodontia simples de dente permanente', '82000875'],
                ['Exodontia simples de dente decíduo', '83000089'],
                ['Exodontia a retalho', '82000816'],
                ['Exodontia de terceiro molar', null],
                ['Remoção de dente incluso ou impactado', '82001286'],
                ['Odontossecção', '82001073'],
                ['Alveoloplastia', '82000034'],
                ['Tratamento de alveolite', '82001650'],
                ['Cirurgia odontológica a retalho', null],
                ['Cirurgia odontológica com aplicação de aloenxerto', '82000344'],
                ['Acompanhamento de tratamento cirúrgico em odontologia', '82000026'],
                ['Controle pós-operatório em odontologia', '82000506'],
            ],
            'Prótese' => [
                ['Coroa provisória sem pino', '85400084'],
                ['Coroa provisória com preparo protético', null],
                ['Reembasamento de coroa provisória', '85400475'],
                ['Provisório para restauração metálica fundida', '85400459'],
                ['Coroa total em cerômero', '85400114'],
                ['Coroa total metálica', '85400149'],
                ['Coroa metalocerâmica', null],
                ['Coroa de porcelana sem metal', '85400106'],
                ['Coroa em zircônia ou dissilicato de lítio', null],
                ['Coroa de porcelana sobre implante', '85400122'],
                ['Prótese sobre implante em porcelana, com componente', null],
                ['Prótese sobre implante em porcelana, sem componente', null],
                ['Provisório sobre implante, com componente', null],
                ['Núcleo metálico fundido', '85400220'],
                ['Pino de fibra de vidro', null],
                ['Núcleo em resina, provisório e coroa de porcelana', null],
                ['Núcleo em resina, provisório e onlay', null],
                ['Onlay de porcelana', null],
                ['Onlay em resina (técnica da matriz transparente)', null],
                ['Faceta de porcelana, com provisório e mock-up', null],
                ['Placa de mordida, com ajustes', null],
                ['Prótese parcial removível com grampos, bilateral', null],
                ['Prótese parcial removível provisória em acrílico', null],
                ['Prótese total caracterizada', null],
                ['Prótese total imediata', null],
                ['Prótese protocolo inferior em acrílico sobre 4 implantes', null],
                ['Recimentação de trabalho protético', '85400467'],
                ['Remoção de prótese fixa', null],
                ['Ajuste oclusal por desgaste seletivo', '85400025'],
                ['Modelos de gesso para planejamento', null],
            ],
            'Implantodontia' => [
                ['Implante osseointegrado', null],
                ['Enxerto ósseo', null],
                ['Levantamento de seio maxilar com enxerto', null],
            ],
            'Ortodontia' => [
                ['Montagem de aparelho fixo metálico', null],
                ['Montagem de aparelho fixo cerâmico', null],
                ['Montagem de aparelho autoligado metálico', null],
                ['Montagem de aparelho autoligado cerâmico', null],
                ['Manutenção mensal de aparelho ortodôntico', null],
                ['Colagem de bráquete em dentes indicados', null],
                ['Remoção de aparelho e contenções', null],
                ['Contenção ortodôntica', null],
                ['Ativação de contenção', null],
                ['Tratamento ortopédico funcional (Haas, máscara facial e outros)', null],
                ['Manutenção de máscara facial', null],
                ['Alinhadores – pacote com 3 placas superiores e inferiores', null],
                ['Alinhador – placa unitária', null],
                ['Tratamento completo com alinhadores transparentes', null],
                ['Mini-implante ortodôntico', null],
                ['Tracionamento dentário', null],
            ],
            'Estética orofacial' => [
                ['Avaliação em estética orofacial', null],
                ['Toxina botulínica – testa e região dos olhos', null],
                ['Toxina botulínica – sorriso gengival', null],
                ['Ácido desoxicólico na papada (por sessão)', null],
            ],
            'Laser' => [
                ['Laserterapia (por sessão)', null],
            ],
        ];
    }
}
