<?php

namespace App\Http\Controllers\Download;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Carbon\CarbonImmutable;
use App\Models\Base;
use App\Services\Download\KintaiReportDownloadService;
use App\Services\CommonService;

class KintaiReportDownloadController extends Controller
{
    public function index()
    {
        // 拠点情報を取得
        $bases = Base::getAll()->get();
        return view('download.kintai_report.index')->with([
            'bases' => $bases,
        ]);
    }

    public function checkSubmitted(Request $request)
    {
        $KintaiReportDownloadService = new KintaiReportDownloadService;

        return response()->json([
            'is_submitted' => $KintaiReportDownloadService->isSubmitted($request->base_id, $request->date),
        ]);
    }

    public function download(Request $request)
    {
        // インスタンス化
        $KintaiReportDownloadService = new KintaiReportDownloadService;
        $CommonService = new CommonService;
        // 出力対象の営業所情報を取得
        $base = $KintaiReportDownloadService->getBase($request->base_id, $request->date);
        // 月初・月末の日付を取得
        $start_end_of_month = $CommonService->getStartEndOfMonth($request->date);
        // 月の情報を取得
        $month_date = $KintaiReportDownloadService->getMonthDate($start_end_of_month['start'], $start_end_of_month['end']);
        // 出力対象の従業員を取得
        $employees = $KintaiReportDownloadService->getDownloadEmployee($start_end_of_month['start'], $start_end_of_month['end'], $request->base_id, $request->date)->get();
        // 出力する勤怠情報を取得
        $kintais = $KintaiReportDownloadService->getDownloadKintai($base['base']['base_name'], $month_date, $employees, $start_end_of_month['start'], $start_end_of_month['end']);
        // nullであれば、出力するデータがないので、処理を中断
        if(is_null($kintais)){
            return redirect()->back()->with([
                'alert_type' => 'error',
                'alert_message' => 'ダウンロードできる勤怠がありません。',
            ]);
        }
        // 週40時間超過情報を取得
        $over40 = $KintaiReportDownloadService->getOver40($month_date, $employees, $start_end_of_month['start'], $start_end_of_month['end']);
        // 有給取得情報を取得
        $paid_leaves = $KintaiReportDownloadService->getPaidLeaves($employees, $start_end_of_month['start'], $start_end_of_month['end']);
        // 時給計算(通常・残業・深夜残業・有給)を取得
        $wages = $KintaiReportDownloadService->getWages($kintais, $over40, $paid_leaves);
        // 表紙に記載するパートの合計人数・合計金額を取得
        $part_total = $KintaiReportDownloadService->getPartTotal($kintais, $wages);
        // 対象月の祝日を取得
        $holidays = $KintaiReportDownloadService->getHolidays($start_end_of_month['start'], $start_end_of_month['end']);
        // 日付情報を取得
        $date_info = $KintaiReportDownloadService->getDateInfo($month_date, $holidays);
        // 国民の祝日に大洋製薬の稼働がある日を取得
        $taiyo_working_times = $KintaiReportDownloadService->getTaiyoWorkingTimeAtHoliday($request->base_id, $month_date, $employees, $start_end_of_month['start'], $start_end_of_month['end']);
        // ブラウザ表示ビューを返す(PDF生成はしない)
        return view('download.kintai_report.show')->with([
            'kintais' => $kintais,
            'month' => $request->date,
            'base' => $base,
            'over40' => $over40,
            'holidays' => $holidays,
            'taiyo_working_times' => $taiyo_working_times,
            'date_info' => $date_info,
            'paid_leaves' => $paid_leaves,
            'wages' => $wages,
            'part_total' => $part_total,
        ]);
    }
}
