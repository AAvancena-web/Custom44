<?php

namespace Database\Seeders;

use App\Models\Site;
use Illuminate\Database\Seeder;

class SiteSeeder extends Seeder
{
    /** The agency's client sites. Re-running only adds missing sites; edits made in the app are kept. */
    public const SITES = [
        ['4 Perfect Cleaning', 'https://4perfectcleaning.com.au'],
        ['Ability Assist', 'https://abilityassist.com.au'],
        ['Activate by Hardrock', 'https://activatebyhardrock.com.au'],
        ['Agent Partners', 'https://agentpartner.com.au/'],
        ['ALZ Carpentry', 'https://alzcarpentrymelb.com.au/'],
        ['Apex Aesthetics', 'https://apexaesthetics.com.au'],
        ['Arrow Turf', 'https://arrowturf.com.au'],
        ['Associated Turf', 'https://associatedturf.com.au'],
        ['ATEIA Photography', 'https://ateiaphotography.com.au'],
        ['ATSCI', 'https://atsci.com.au'],
        ['Australian Pool & Spa Barrier Inspections', 'https://australianpoolandspabarrierinspections.com.au'],
        ['Australian Range Hoods', 'https://australianrangehoods.com.au'],
        ['Baccara Store', 'https://baccarastore.com.au'],
        ['BPIM', 'https://buildingpropertyinspections.com.au'],
        ['Bridging Potentials', 'https://bridgingpotentials.com.au'],
        ['BSEDS', 'https://bseds.com.au'],
        ['Calamvale Central Family Practice', 'https://calamvaledoctors.com.au'],
        ['Carindale Medical', 'https://carindalemedical.com.au'],
        ['CK Renovations', 'https://ck-plumbing.com.au/'],
        ['CMAC Electrical', 'https://cmacelectrical.com.au'],
        ['Confidence Control', 'https://confidencecontrol.com.au'],
        ['CQ Pool & Aquatic Services', 'https://cqpas.com.au'],
        ['CT Auto Parts', 'https://ctautoparts.com.au'],
        ['Custom 44', 'https://custom44.com.au'],
        ['Detail Your Ride Car Detailing', 'https://detailyourride.com.au'],
        ['Diamond Blinds', 'https://diamondblinds.com.au'],
        ['Doctors At Bayside', 'https://doctorsatbayside.com.au'],
        ['Elite Chippy Maintenance', 'https://elitechippyservices.com.au/'],
        ['Elite Renewables', 'https://eliterenewables.com.au'],
        ['Eloping Weddings', 'https://elopingweddings.com.au'],
        ['Exclusive Refurb Solutions', 'https://exclusiverefurbsolutions.com.au'],
        ['Fyshwick Appliance Repairs', 'https://fyshwickappliancesrepair.com.au'],
        ['Greenarmy Services', 'https://greenarmyservices.com.au'],
        ['Household Appliance Repairs', 'https://householdappliancerepairs.com.au'],
        ['Hustle Installations', 'https://hustleinstallations.com.au'],
        ['Hybrid Haus', 'https://hybridhaus.com.au'],
        ['In Charge Services', 'https://inchargeservices.com.au'],
        ['IRS Group', 'https://irsgroup.com.au'],
        ['Kirra Services', 'http://kirraservices.com.au'],
        ["Kurt's Glass Pool Fencing", 'http://kurtspoolfencing.au'],
        ['Low Price Rubbish Removals', 'https://lowpricerubbishremovals.com.au'],
        ['Metro Appliance Repairs', 'https://metrohouseholdappliancerepairs.com.au'],
        ['Monarc Developments', 'https://www.monarcdevelopments.com.au/'],
        ['Monkey Transfer', 'https://monkeytransfers.com.au'],
        ['Mulching Services', 'https://mulchingservices.com.au'],
        ['MW Homes', 'https://mwhomes.com.au'],
        ['Narrowtech', 'https://narrowtech.com.au'],
        ['NJB Electrical Services', 'https://njbelectrical.com.au'],
        ['North Tas Concrete', 'https://northtasconcrete.com.au'],
        ['Ocean Beach Blinds', 'https://oceanbeachblinds.com.au'],
        ['Pallara Medical', 'https://pallaradoctors.com.au'],
        ['Picture Perfect Products', 'https://pictureperfectproducts.com.au'],
        ['Point 2 Point Physiotherapy', 'https://p2pphysiotherapy.com.au'],
        ['Power Motor Electrical', 'https://pmesolar.com.au/'],
        ['Precision Painting Aus', 'https://precisionpaintingaus.com.au'],
        ['Roofing Repairs Central Coast', 'https://roofingrepairscentralcoast.com.au'],
        ['Saltvu Builders', 'https://saltvu.com.au'],
        ['SC Garage Doors', 'https://scdoors.com.au'],
        ['Shad Artisan Coatings', null],
        ['Skip2u', 'https://skip2u.com.au'],
        ['Sydney Plumb Jobs', 'https://sydneyplumbjobs.com.au'],
        ['TasTow', 'https://tastow.com.au'],
        ['VIP Reblocking', 'https://vipreblocking.au'],
        ['VV Glass', 'https://vvglass.com.au'],
        ['Williams Excavations', 'https://williamsexcavations.com.au'],
    ];

    public function run(): void
    {
        foreach (self::SITES as [$name, $url]) {
            Site::firstOrCreate(['name' => $name], ['url' => $url]);
        }

        $this->command?->info(count(self::SITES).' client sites in the list; '.Site::count().' sites in the database.');
    }
}
