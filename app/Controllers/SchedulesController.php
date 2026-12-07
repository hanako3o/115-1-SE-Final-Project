<?php

namespace App\Controllers;

use App\Models\ScheduleModel;

class SchedulesController extends BaseController
{
    protected $scheduleModel;

    public function __construct()
    {
        $this->scheduleModel = new ScheduleModel();
    }

    // 排課主頁：列出目前登入老師自己的課程
    public function index()
    {
        if (! auth()->loggedIn()) {
            return redirect()->to('/login');
        }

        $teacherId = auth()->id();
        $schedules = $this->scheduleModel
            ->where('teacher_id', $teacherId)
            ->orderBy('schedule_date', 'ASC')
            ->orderBy('start_time', 'ASC')
            ->findAll();

        return view('schedules/index', [
            'schedules' => $schedules,
            'isAdmin'   => auth()->user()->inGroup('admin'),
        ]);
    }

    // 新增志願排課時段
    public function create()
    {
        if (! auth()->loggedIn()) {
            return redirect()->to('/login');
        }

        $date = $this->request->getPost('schedule_date');
        $dayOfWeek = $date ? (int) date('N', strtotime($date)) : null;

        $this->scheduleModel->insert([
            'teacher_id'    => auth()->id(),
            'room_id'       => $this->request->getPost('room_id') ?: null,
            'course_name'   => $this->request->getPost('course_name'),
            'schedule_date' => $date,
            'day_of_week'   => $dayOfWeek,
            'start_time'    => $this->request->getPost('start_time'),
            'end_time'      => $this->request->getPost('end_time'),
            'status'        => 'pending',
        ]);

        return redirect()->to('/schedules')->with('message', '志願排課已成功登記！');
    }

    // 修改自己的排課
    public function update($id)
    {
        if (! auth()->loggedIn()) {
            return redirect()->to('/login');
        }

        $schedule = $this->scheduleModel->find($id);

        // 權限檢查：非管理員只能修改自己的課程
        if (! $schedule || ($schedule['teacher_id'] != auth()->id() && ! auth()->user()->inGroup('admin'))) {
            return redirect()->to('/schedules')->with('error', '無權限修改此課程！');
        }

        $date = $this->request->getPost('schedule_date');
        $dayOfWeek = $date ? (int) date('N', strtotime($date)) : null;

        $this->scheduleModel->update($id, [
            'room_id'       => $this->request->getPost('room_id') ?: null,
            'course_name'   => $this->request->getPost('course_name'),
            'schedule_date' => $date,
            'day_of_week'   => $dayOfWeek,
            'start_time'    => $this->request->getPost('start_time'),
            'end_time'      => $this->request->getPost('end_time'),
        ]);

        return redirect()->to('/schedules')->with('message', '課程排課已更新！');
    }

    // 刪除自己的排課
    public function delete($id)
    {
        if (! auth()->loggedIn()) {
            return redirect()->to('/login');
        }

        $schedule = $this->scheduleModel->find($id);

        // 權限檢查：非管理員只能刪除自己的課程
        if (! $schedule || ($schedule['teacher_id'] != auth()->id() && ! auth()->user()->inGroup('admin'))) {
            return redirect()->to('/schedules')->with('error', '無權限刪除此課程！');
        }

        $this->scheduleModel->delete($id);

        return redirect()->to('/schedules')->with('message', '排課紀錄已刪除！');
    }
}