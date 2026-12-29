<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class AkapMonthly extends Model
{

    public function scopeGetTripRouteGroup($query, $id = null)
    {
        $query = DB::table('trip_route_group');
        if ($id != null) {
            $query = $query->where('id', $id);
        }
        $query = $query->select('*')->get();

        return $query;
    }

    public function scopeGetTarget($query, $param)
    {
        $query = DB::table('report_target_akap');
        $query = $query->where('month', $param['month'])->where('year', $param['year']);;
        $query = $query->select('*')->get();

        return $query;
    }

    public function scopeGetTripGroup($query, $param)
    {
        $query = DB::table('trip');
        if (isset($param['trip_route_group'])) {
            $query = $query->whereIn('route', $param['trip_route_group']);
        }
        return $query->pluck('trip_id');
    }

    public function scopeGetTripAssignGroup($query, $param)
    {
        $query = DB::table('trip_assign');
        if (isset($param['trip_group'])) {
            $query = $query->whereIn('trip', $param['trip_group']);
        }
        return $query->pluck('id');
    }

    public function scopeGetMonthlyTickets($query, $month, $year, $isBuy = false, $tripRouteIds = [])
    {
        $dateColumn = $isBuy ? 'tb.date' : 'tb.booking_date';
        $tickets = $this->paidPassengerTickets($query)->select([
                'tbh.booking_code',
                'tbh.booker',
                'tpp.ticket_number',
                'tb.adult AS passenger_count_tb',
                'tb.price AS tb_price',
                'tpp.price AS tp_price',
                'tpp.seat_number',
                'tpp.cancel AS tp_cancel',
                'tb.booking_date as departure_date',
                'tb.pickup_trip_location', 
                'tb.drop_trip_location', 
                'ft.type', 
                'ft.id AS type_id', 
                'tb.trip_route_id',
                'tb.trip_id_no',
                'tb.tras_id',
                'tb.date as buy_date',
            ])
            ->leftJoin('fleet_type as ft', 'tpp.fleet_type', '=', 'ft.id')
            ->when(!empty($tripRouteIds), function ($q) use ($tripRouteIds) {
                return $q->whereIn('tb.trip_route_id', $tripRouteIds);
            });

        // Keep the existing behavior for inputs Carbon might normalize.
        if (preg_match('/\A[1-9][0-9]{3}-(?:0?[1-9]|1[0-2])\z/', "$year-$month")) {
            $monthStart = Carbon::create($year, $month, 1);
            $nextMonth = $monthStart->copy()->addMonth();
            $tickets->where($dateColumn, '>=', $monthStart->toDateString())
                ->where($dateColumn, '<', $nextMonth->toDateString());
        } else {
            $tickets->whereMonth($dateColumn, $month)->whereYear($dateColumn, $year);
        }

        return $tickets->orderBy('tbh.id', 'desc')->get();
    }

    private function paidPassengerTickets($query)
    {
        return $query->from('tkt_booking_head as tbh')
            ->join('tkt_booking as tb', 'tb.booking_code', '=', 'tbh.booking_code')
            ->join('tkt_passenger_pcs as tpp', 'tpp.booking_id', '=', 'tb.id_no')
            ->where('tbh.payment_status', 1)
            ->where('tpp.cancel', 0);
    }

    public function scopeGetDailyTickets($query, $dateStart, $dateEnd, $isBuy = false, $tripRouteIds = [])
    {
        return $query->select([
                'tbh.booking_code',
                'tbh.booker',
                'tpp.ticket_number',
                'tb.adult AS passenger_count_tb',
                'tb.price AS tb_price',
                'tpp.price AS tp_price',
                'tpp.seat_number',
                'tpp.cancel AS tp_cancel',
                'tb.booking_date as departure_date',
                'tb.pickup_trip_location',
                'tb.drop_trip_location',
                'ft.type',
                'ft.id AS type_id',
                'tb.trip_route_id',
                'tb.trip_id_no',
                'tb.tras_id',
                'tb.date as buy_date',
            ])
            ->from('tkt_booking_head as tbh')
            ->join('tkt_booking as tb', 'tb.booking_code', '=', 'tbh.booking_code')
            ->join('tkt_passenger_pcs as tpp', 'tpp.booking_id', '=', 'tb.id_no')
            ->leftJoin('fleet_type as ft', 'tpp.fleet_type', '=', 'ft.id')
            ->where('tbh.payment_status', 1)
            ->where('tpp.cancel', 0)
            ->when($isBuy, function ($q) use ($dateStart, $dateEnd) {
                return $q->whereDate('tb.date', '>=', $dateStart)
                         ->whereDate('tb.date', '<=', $dateEnd);
            }, function ($q) use ($dateStart, $dateEnd) {
                return $q->whereDate('tb.booking_date', '>=', $dateStart)
                         ->whereDate('tb.booking_date', '<=', $dateEnd);
            })
            ->when(!empty($tripRouteIds), function ($q) use ($tripRouteIds) {
                return $q->whereIn('tb.trip_route_id', $tripRouteIds);
            })
            ->orderBy('tb.booking_date', 'asc')
            ->get();
    }

    // =====================

    public function scopeGetTripRouteGroupByName($query, $name)
    {
        $query = DB::table('trip_route_group');
        $query = $query->where('name_x', $name);
        $query = $query->select('*')->get();

        return $query;
    }

    public function scopeGetTripAssignOpen($query, $param)
    {
        $query = DB::table('trip_assign_temporary as tat');
        if (isset($param['trip_assign_group'])) {
            $query = $query->whereIn('tat.assign_id', $param['trip_assign_group']);
        }
        $query = $query
            ->join('trip_assign as tras', 'tras.id', '=', 'tat.assign_id')
            ->join('fleet_registration as fr', 'fr.id', '=', 'tras.fleet_registration_id')
            ->whereMonth('tat.date', $param['month'])
            ->whereYear('tat.date', $param['year'])
            ->select('tat.*', 'fr.reg_no')->get();

        return $query;
    }

    public function scopeGetTripAssignClose($query, $param)
    {
        $query = DB::table('trip_assign_dayoff as tad');
        if (isset($param['assign_id'])) {
            $query = $query->whereIn('assign_id', $param['assign_id']);
        }
        $query = $query
            ->join('trip_assign as tras', 'tras.id', '=', 'tad.assign_id')
            ->join('fleet_registration as fr', 'fr.id', '=', 'tras.fleet_registration_id')
            ->whereMonth('tad.date', $param['month'])
            ->whereYear('tad.date', $param['year'])
            ->select('tad.*', 'fr.reg_no')->get();

        return $query;
    }

    public function scopeGetTripAssign($query, $param)
    {

        $query = DB::table('trip_route as tr')
            ->join('trip as trip', 'trip.route', '=', 'tr.id')
            ->join('trip_assign as ta', 'ta.trip', '=', 'trip.trip_id');

        if (isset($param['start_point']) && isset($param['end_point'])) {
            $query = $query
                ->where('tr.start_point', $param['start_point'])
                ->where('tr.end_point', $param['end_point']);
        }
        $query = $query->select('ta.id')->get();

        return $query;
    }
    
    public function scopeGetSelling($query, $param)
    {
        $query = DB::table('tkt_booking_head as tbh')
            ->join('tkt_booking as tb', 'tbh.booking_code', '=', 'tb.booking_code')
            ->join('tkt_passenger_pcs as tpp', 'tb.id_no', '=', 'tpp.booking_id')
            ->where('tbh.payment_status', 1)
            ->where('tpp.cancel', 0);

        if (!empty($param['trip_group'])) {
            $query->whereIn('tb.trip_id_no', $param['trip_group']);
        }

        $getData = $query->whereMonth('tb.date', $param['month'])
            ->whereYear('tb.date', $param['year'])
            ->select(
                'tb.date',
                'tb.booking_date',
                DB::raw('CASE WHEN tbh.total_seat = 0 THEN 0 ELSE tbh.total_price / tbh.total_seat END AS price_per_seat'),
            )
            ->orderBy('tb.booking_date', 'asc')
            ->get();

        $totalPriceSelling = 0;
        $monthlyPrice = [];

        foreach ($getData as $value) {
            $price = $value->price_per_seat;
            $totalPriceSelling += $price;
            $yearMonth = date('Y-n', strtotime($value->booking_date));
            $monthlyPrice[$yearMonth] = ($monthlyPrice[$yearMonth] ?? 0) + $price;
        }

        $result = new \stdClass();
        $result->total_price_selling = $totalPriceSelling;
        $result->monthly_price = $monthlyPrice;

        return $result;
    }

    public function scopeGetIncome($query, $param)
    {
        $query = DB::table('tkt_booking_head as tbh')
            ->join('tkt_booking as tb', 'tbh.booking_code', '=', 'tb.booking_code')
            ->join('tkt_passenger_pcs as tpp', 'tb.id_no', '=', 'tpp.booking_id')
            ->where('tbh.payment_status', 1)
            ->where('tpp.cancel', 0);

        if (!empty($param['trip_group'])) {
            $query->whereIn('tb.trip_id_no', $param['trip_group']);
        }

        $query->whereMonth('tb.booking_date', $param['month'])
            ->whereYear('tb.booking_date', $param['year']);

        return $query->sum(DB::raw("
            CASE 
            WHEN tbh.total_price = 0 THEN 0
            ELSE (tbh.total_price / tbh.total_seat)
            END
        "));
    }

    public function scopeGetDailyPassengerCounts($query, $param)
    {
        $query = DB::table('tkt_booking as tb')
            ->join('tkt_booking_head as tbh', 'tb.booking_code', '=', 'tbh.booking_code')
            ->join('tkt_passenger_pcs as tpp', 'tb.id_no', '=', 'tpp.booking_id')
            ->where('tbh.payment_status', 1)
            ->where('tpp.cancel', 0)
            ->whereMonth('tb.booking_date', $param['month'])
            ->whereYear('tb.booking_date', $param['year']);

        if (!empty($param['trip_group'])) {
            $query->whereIn('tb.trip_id_no', $param['trip_group']);
        }

        return $query->groupBy(DB::raw('DAY(tb.booking_date)'))
            ->select(
                DB::raw('DAY(tb.booking_date) as date'),
                DB::raw('COUNT(tpp.id) AS seat')
            )
            ->pluck('seat', 'date');
    }

    public function scopeGetDailyPassengerCountsByRoute($query, $param, $routes = [])
    {
        $query = DB::table('tkt_booking as tb')
            ->join('tkt_booking_head as tbh', 'tb.booking_code', '=', 'tbh.booking_code')
            ->join('tkt_passenger_pcs as tpp', 'tb.id_no', '=', 'tpp.booking_id')
            ->where('tbh.payment_status', 1)
            ->where('tpp.cancel', 0)
            ->whereMonth('tb.booking_date', $param['month'])
            ->whereYear('tb.booking_date', $param['year']);

        if (!empty($routes)) {
            $query->whereIn('tb.trip_route_id', $routes);
        }

        if (empty($param['trip_group'])) {
            // do nothing
        } else {
            $query->whereIn('tb.trip_id_no', $param['trip_group']);
        }

        return $query->groupBy('tb.trip_route_id', DB::raw('DAY(tb.booking_date)'))
            ->select(
                DB::raw('DAY(tb.booking_date) as date'),
                'tb.trip_route_id',
                DB::raw('COUNT(tpp.id) AS seat')
            )
            ->get();
    }

    public function scopeGetMonthlyIncomeAndSeats($query, $param)
    {
        $query = DB::table('tkt_booking as tb')
            ->join('tkt_booking_head as tbh', 'tb.booking_code', '=', 'tbh.booking_code')
            ->join('tkt_passenger_pcs as tpp', 'tb.id_no', '=', 'tpp.booking_id')
            ->where('tbh.payment_status', 1)
            ->where('tpp.cancel', 0)
            ->whereMonth('tb.booking_date', $param['month'])
            ->whereYear('tb.booking_date', $param['year']);

        if (!empty($param['trip_group'])) {
            $query->whereIn('tb.trip_id_no', $param['trip_group']);
        }
        
        $getData = $query->select(
            'tb.booking_date',
            'tb.date',
            'tb.booking_code',
            'tpp.ticket_number',
            'tb.adult as friends',
            'tb.price as tb_price',
            'tpp.price as tp_price',
        )->get();

        $sumSeat = 0;
        $sumPrice = 0;
        $monthlyPrice = [];

        foreach ($getData as $key => $value) {
            $sumSeat++;
            $yearMonth = date('Y-n', strtotime($value->date));
            if ($value->tp_price) {
                $price = $value->tp_price;
            } else {
                $price = intval($value->tb_price) / intval($value->friends);
            }
            $sumPrice += $price;
            $monthlyPrice[$yearMonth] = ($monthlyPrice[$yearMonth] ?? 0) + $price;
        }

        $result['seat'] = $sumSeat;
        $result['price'] = $sumPrice;
        $result['monthly_price'] = $monthlyPrice;

        return $result;
    }

    public function scopeGetTicketingSupport($query, $param)
    {
        $query = DB::table('tkt_booking as tb');
        if (isset($param['trip_group'])) {
            $query = $query->whereIn('tb.trip_id_no', $param['trip_group']);
        }
        $query = $query->whereMonth('tb.booking_date', $param['month'])
            ->whereYear('tb.booking_date', $param['year'])
            ->join('tkt_booking_head AS tbh', 'tbh.booking_code', '=', 'tb.booking_code')
            ->where('tbh.payment_status', 1)
            ->select(
                DB::raw('tbh.booker, tb.total_seat AS passengger')
            )
            ->get();

        return $query;
    }

    public function scopeGetAkapClassInfoList($query, $param)
    {
        return $this->assignmentClassInfo($param)
            ->where('tras.status', 1)
            ->orderBy('tras.id')
            ->get();
    }

    public function scopeGetInactiveClassInfoWithTickets($query, $param, array $scheduledAssignIds)
    {
        $monthStart = Carbon::create($param['year'], $param['month'], 1);
        $nextMonth = $monthStart->copy()->addMonth();
        // Materialize one set of ticketed assignments for the month before joining fleet classes.
        $ticketAssignments = $this->paidPassengerTickets(DB::query())
            ->select('tb.tras_id')
            ->distinct()
            ->where('tb.booking_date', '>=', $monthStart->toDateString())
            ->where('tb.booking_date', '<', $nextMonth->toDateString());

        if (isset($param['trip_route_group'])) {
            $ticketAssignments->whereIn('tb.trip_route_id', $param['trip_route_group']);
        }

        return $this->assignmentClassInfo($param)
            ->joinSub($ticketAssignments, 'ticket_assignments', 'ticket_assignments.tras_id', '=', 'tras.id')
            ->where('tras.status', 0)
            ->whereNotIn('tras.id', $scheduledAssignIds)
            ->distinct()
            ->orderBy('tras.id')
            ->get();
    }

    private function assignmentClassInfo($param)
    {
        $query = DB::table('trip as tr');
        if (isset($param['trip_route_group'])) {
            $query = $query->whereIn('tr.route', $param['trip_route_group']);
        }
        return $query
            ->select(
                'tr.route as trip_route_id',
                'tr.trip_title as trip',
                'tras.fleet_registration_id',
                'tras.status',
                'tras.id as tras_id',
                'tras.assign_time',
                'fr.reg_no as bus',
                'frt.registration',
                'ft.id as fleet_type',
                'ft.type',
                'ft.total_seat',
            )
            ->join('trip_assign AS tras', 'tr.trip_id', '=', 'tras.trip')
            ->join('fleet_registration AS fr', 'tras.fleet_registration_id', '=', 'fr.id')
            ->join('fleet_registration_type AS frt', 'fr.reg_no', '=', 'frt.registration')
            ->join('fleet_type AS ft', 'frt.type', '=', 'ft.id');
    }

    public function scopeGetTemporaryOff($query, $param)
    {
        $monthStart = Carbon::create($param['year'], $param['month'], 1)->startOfMonth()->toDateString();
        $monthEnd = Carbon::create($param['year'], $param['month'], 1)->endOfMonth()->toDateString();

        $query = DB::table('trip as tr');
        if (isset($param['trip_route_group'])) {
            $query = $query->whereIn('tr.route', $param['trip_route_group']);
        }
        $query = $query->select(
            'tras.id as tras_id',
            'tras.fleet_registration_id',
            'tad.date',
            'tad.date_finish',
            'tr.route',
            'fr.reg_no as bus',
            'frt.registration',
            'tad.causes',
        )
            ->join('trip_assign AS tras', 'tr.trip_id', '=', 'tras.trip')
            ->join('trip_assign_dayoff AS tad', 'tras.id', '=', 'tad.assign_id')
            ->join('fleet_registration AS fr', 'tras.fleet_registration_id', '=', 'fr.id')
            ->join('fleet_registration_type AS frt', 'fr.reg_no', '=', 'frt.registration')
            ->where('tras.status', '1')
            ->where('tad.date', '<=', $monthEnd)
            ->where('tad.date_finish', '>=', $monthStart)
            ->groupBy("tad.id")
            ->get();

        return $query;
    }

    public function scopeGetTemporaryOn($query, $param)
    {
        $monthStart = Carbon::create($param['year'], $param['month'], 1)->startOfMonth()->toDateString();
        $monthEnd = Carbon::create($param['year'], $param['month'], 1)->endOfMonth()->toDateString();

        $query = DB::table('trip as tr');

        if (isset($param['trip_route_group'])) {
            $query = $query->whereIn('tr.route', $param['trip_route_group']);
        }
        $query = $query->select(
            'tras.id as tras_id',
            'tras.fleet_registration_id',
            'tat.date',
            'tat.date_finish',
            'tr.route',
            'fr.reg_no as bus',
            'frt.registration',
            'tat.causes',
        )
            ->join('trip_assign AS tras', 'tr.trip_id', '=', 'tras.trip')
            ->join('trip_assign_temporary AS tat', 'tras.id', '=', 'tat.assign_id')
            ->join('fleet_registration AS fr', 'tras.fleet_registration_id', '=', 'fr.id')
            ->join('fleet_registration_type AS frt', 'fr.reg_no', '=', 'frt.registration')
            ->where('tras.status', 0)
            ->where('tat.date', '<=', $monthEnd)
            ->where('tat.date_finish', '>=', $monthStart)
            ->groupBy("tat.id")
            ->get();

        return $query;
    }

    public function scopeGetDailyTemporaryOff($query, $dateStart, $dateEnd, $tripRouteIds = [])
    {
        $query = DB::table('trip as tr');
        if (!empty($tripRouteIds)) {
            $query->whereIn('tr.route', $tripRouteIds);
        }
        return $query->select(
            'tras.id as tras_id',
            'tras.fleet_registration_id',
            'tad.date',
            'tad.date_finish',
            'tr.route',
            'fr.reg_no as bus',
            'frt.registration',
            'tad.causes',
        )
            ->join('trip_assign AS tras', 'tr.trip_id', '=', 'tras.trip')
            ->join('trip_assign_dayoff AS tad', 'tras.id', '=', 'tad.assign_id')
            ->join('fleet_registration AS fr', 'tras.fleet_registration_id', '=', 'fr.id')
            ->join('fleet_registration_type AS frt', 'fr.reg_no', '=', 'frt.registration')
            ->where('tras.status', '1')
            ->where('tad.date', '<=', $dateEnd)
            ->where('tad.date_finish', '>=', $dateStart)
            ->groupBy("tad.id")
            ->get();
    }

    public function scopeGetDailyTemporaryOn($query, $dateStart, $dateEnd, $tripRouteIds = [])
    {
        $query = DB::table('trip as tr');
        if (!empty($tripRouteIds)) {
            $query->whereIn('tr.route', $tripRouteIds);
        }
        return $query->select(
            'tras.id as tras_id',
            'tras.fleet_registration_id',
            'tat.date',
            'tat.date_finish',
            'tr.route',
            'fr.reg_no as bus',
            'frt.registration',
            'tat.causes',
        )
            ->join('trip_assign AS tras', 'tr.trip_id', '=', 'tras.trip')
            ->join('trip_assign_temporary AS tat', 'tras.id', '=', 'tat.assign_id')
            ->join('fleet_registration AS fr', 'tras.fleet_registration_id', '=', 'fr.id')
            ->join('fleet_registration_type AS frt', 'fr.reg_no', '=', 'frt.registration')
            ->where('tras.status', 0)
            ->where('tat.date', '<=', $dateEnd)
            ->where('tat.date_finish', '>=', $dateStart)
            ->groupBy("tat.id")
            ->get();
    }

    public function scopeGetTemporaryOnClassInfo($query, $param)
    {
        $monthStart = Carbon::create($param['year'], $param['month'], 1)->startOfMonth()->toDateString();
        $monthEnd = Carbon::create($param['year'], $param['month'], 1)->endOfMonth()->toDateString();

        return $this->assignmentClassInfo($param)
            ->addSelect('tat.date', 'tat.date_finish')
            ->join('trip_assign_temporary AS tat', 'tras.id', '=', 'tat.assign_id')
            ->where('tras.status', 0)
            ->where('tat.date', '<=', $monthEnd)
            ->where('tat.date_finish', '>=', $monthStart)
            ->get();
    }
}
