<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Domain\Templates;

/**
 * The evolution templates a new clinic starts with, editable like any other
 * (RN-PRO-003, D-080): the set the legacy shipped, with spelling fixed (T-197).
 */
final class DefaultNoteTemplates
{
    /**
     * @return array<string, list<string>> category name => phrases, in order
     */
    public static function all(): array
    {
        return [
            'Cirurgia' => [
                'Enxerto ósseo',
                'Exodontia com implante imediato',
                'Exodontia de dentes inclusos',
                'Exodontia de dente decíduo',
                'Exodontia simples',
                'Implante dentário',
                'Reabertura de implante',
                'Remoção de sutura',
            ],
            'Clínica geral e prevenção' => [
                'Exame clínico e plano de tratamento',
                'Profilaxia e raspagem supragengival',
                'Radiografia digital',
            ],
            'Consulta odontológica inicial' => [
                'Acompanhamento de tratamento/procedimento cirúrgico',
                'Condicionamento em odontologia',
                'Consulta de estomatologia',
                'Consulta odontológica (falta)',
                'Consulta odontológica de urgência',
                'Diagnóstico e planejamento para tratamento odontológico',
                'Diagnóstico por meio de enceramento',
                'Diagnóstico por meio de procedimentos laboratoriais',
                'Fotografia',
                'Modelos ortodônticos',
            ],
            'Dentística' => [
                '1ª sessão de clareamento no consultório (peróxido de carbamida 38%)',
                '2ª sessão de clareamento no consultório',
                '3ª sessão de clareamento no consultório',
                'Curativo com cimento de ionômero de vidro',
                'Entrega do kit de clareamento caseiro e orientações',
                'Faceta em resina fotopolimerizável',
                'Forramento com hidróxido de cálcio',
                'Forramento com hidróxido de cálcio e ionômero de vidro',
                'Moldagem para clareamento',
                'Reconstrução em resina fotopolimerizável',
                'Reparo em resina fotopolimerizável',
                'Restauração em resina fotopolimerizável, 1 face',
                'Restauração em resina fotopolimerizável, 2 faces',
                'Restauração em resina fotopolimerizável, 3 faces',
            ],
            'Endodontia' => [
                'Abscesso endodôntico',
                'Abertura endodôntica',
                'Apicectomia com retro-obturação',
                'Curativo com Ca(OH)₂',
                'Curativo com Otosporin',
                'Curativo com tricresol',
                'Curativo de demora em endodontia',
                'Dente em necrose pulpar',
                'Dente em pulpite irreversível',
                'Endodontia preventiva',
                'Instrumentação dos canais',
                'Lesão periapical',
                'Obturação dos canais',
                'Remoção de núcleo intrarradicular',
                'Remoção de núcleo metálico',
                'Retratamento endodôntico',
            ],
            'Estética' => [
                'Avaliação',
                'Drenagem linfática',
                'Lifting facial',
                'Limpeza de pele',
                'Massagem modeladora',
                'Massagem pós-operatória',
                'Massagem relaxante',
                'Sobrancelha',
                'Tratamento Manthus (sessão)',
            ],
            'Estética orofacial' => [
                'Aplicação de toxina botulínica',
                'Aplicação de ácido desoxicólico',
            ],
            'Laser' => [
                'Laserterapia',
            ],
            'Ortodontia' => [
                'Colagem de bráquete nos dentes assinalados',
                'Contenção fixa inferior',
                'Contenção inferior (móvel)',
                'Contenção superior (móvel)',
                'Invisalign (alinhadores)',
                'Mensalidade',
                'Montagem de aparelho cerâmico',
                'Montagem de aparelho metálico',
                'Remoção de aparelho (normal/cerâmico)',
                'Mini-implantes de ancoragem ortodôntica',
            ],
            'Periodontia' => [
                'Aumento de coroa clínica',
                'Educação em saúde bucal',
                'Enxerto de tecido conjuntivo',
                'Enxerto gengival livre',
                'Gengivectomia/gengivoplastia',
                'RAP aberta. Segmento:',
                'RAP fechada subgengival. Segmento:',
                'Tratamento periodontal de manutenção',
            ],
            'Prótese' => [
                'Afastamento gengival e moldagem com silicona de adição para coroa de porcelana',
                'Cimentação com fosfato de zinco da prótese sobre implante',
                'Cimentação da coroa de porcelana com fosfato de zinco',
                'Cimentação do núcleo com fosfato de zinco, reembasamento e colagem do provisório',
                'Cimentação do onlay de porcelana com cimento resinoso dual',
                'Entrega da placa para bruxismo e ajuste',
                'Facetas: cimentação da faceta de porcelana com cimento fotopolimerizável',
                'Facetas: mostra do enceramento e prova do mock-up',
                'Facetas: preparo, moldagem e instalação dos provisórios de resina bisacrílica a partir do enceramento',
                'Facetas: provas e ajustes',
                'Fotografias',
                'Instalação da PPR e ajustes',
                'Instalação da PSI parafusada e selamento oclusal com resina',
                'Instalação da prótese total e ajustes',
                'Instalação do componente do implante e do provisório',
                'Moldagem do implante/componente',
                'Moldagem em alginato para modelos de estudo',
                'Moldagem funcional para prótese total',
                'Moldagem para PPR',
                'Preparo dos dentes para PPR (eixo de inserção e nichos de apoio)',
                'Preparo e moldagem para onlay de porcelana',
                'Preparo e moldagem para núcleo e provisório',
                'Preparo, confecção e colagem do provisório',
                'Prova da coroa de porcelana e ajustes',
                'Prova da estrutura metálica',
                'Prova do plano de altura (rodetes de cera)',
                'Prova dos dentes',
                'Reembasamento de PPR',
                'Reembasamento de prótese total',
                'Remoção de coroa',
                'Repreparo, reembasamento e colagem do provisório',
            ],
            'Radiologia' => [
                'Levantamento periapical',
                'Levantamento radiográfico',
                'Radiografia interproximal (bite-wing)',
                'Radiografia periapical',
            ],
        ];
    }
}
