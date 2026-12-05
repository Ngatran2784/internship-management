<?php
declare(strict_types=1);

namespace App\Services;

use InvalidArgumentException;
use SplQueue;

/** Successive shortest augmenting paths with lexicographic integer costs. */
final class MinCostMaxFlow
{
    private const DIMENSIONS = 8;

    /**
     * @param array<int,int> $topics Topic ID => remaining capacity
     * @param array<int,array{capacity:int,topics:int[]}> $supervisors
     * @param array<int,array<int,int[]>> $options Student ID => topic ID => cost vector
     * @return array<int,int> Student ID => topic ID
     */
    public function solve(array $topics, array $supervisors, array $options): array
    {
        ksort($topics);
        ksort($supervisors);
        ksort($options);
        $bound = intdiv(PHP_INT_MAX, max(2, 2 + count($topics) + count($supervisors) + count($options)));
        $zero = array_fill(0, self::DIMENSIONS, 0);
        $edges = [];
        $graph = [0 => [], 1 => []];
        $add = static function (int $from, int $to, int $capacity, array $cost) use (&$edges, &$graph): int {
            $id = count($edges);
            $edges[] = [$to, $capacity, $cost];
            $edges[] = [$from, 0, array_map(static fn(int $value): int => -$value, $cost)];
            $graph[$from][] = $id;
            $graph[$to][] = $id + 1;
            return $id;
        };

        $topicNodes = [];
        foreach ($supervisors as $supervisor) {
            $supervisorNode = count($graph);
            $add($supervisorNode, 1, max(0, $supervisor['capacity']), $zero);
            $topicIds = $supervisor['topics'];
            sort($topicIds, SORT_NUMERIC);
            foreach ($topicIds as $topicId) {
                if (!isset($topics[$topicId]) || isset($topicNodes[$topicId])) {
                    throw new InvalidArgumentException('Mỗi đề tài phải có đúng một giảng viên phụ trách.');
                }
                $topicNodes[$topicId] = count($graph);
                $add($topicNodes[$topicId], $supervisorNode, max(0, $topics[$topicId]), $zero);
            }
        }

        $choiceEdges = [];
        foreach ($options as $student => $choices) {
            $studentNode = count($graph);
            $add(0, $studentNode, 1, $zero);
            ksort($choices);
            foreach ($choices as $topicId => $cost) {
                if (!isset($topicNodes[$topicId]) || !array_is_list($cost) || count($cost) !== self::DIMENSIONS) {
                    throw new InvalidArgumentException('Cạnh phân công không hợp lệ.');
                }
                foreach ($cost as $value) {
                    if (!is_int($value) || $value < 0 || $value > $bound) {
                        throw new InvalidArgumentException('Chi phí cạnh nằm ngoài giới hạn số nguyên.');
                    }
                }
                $choiceEdges[$student][$topicId] = $add($studentNode, $topicNodes[$topicId], 1, $cost);
            }
        }

        // The residual network starts with nonnegative costs. After each
        // shortest augmentation it has no reachable negative cost cycle.
        while (true) {
            $distance = [0 => $zero];
            $previous = [];
            $queued = [0 => true];
            $queue = new SplQueue();
            $queue->enqueue(0);
            while (!$queue->isEmpty()) {
                $from = $queue->dequeue();
                unset($queued[$from]);
                foreach ($graph[$from] as $id) {
                    [$to, $capacity, $cost] = $edges[$id];
                    if ($capacity === 0) {
                        continue;
                    }
                    $candidate = [];
                    foreach ($cost as $i => $value) {
                        $candidate[] = $distance[$from][$i] + $value;
                    }
                    if (isset($distance[$to]) && ($candidate <=> $distance[$to]) >= 0) {
                        continue;
                    }
                    $distance[$to] = $candidate;
                    $previous[$to] = $id;
                    if (!isset($queued[$to])) {
                        $queue->enqueue($to);
                        $queued[$to] = true;
                    }
                }
            }
            if (!isset($previous[1])) {
                break;
            }
            for ($node = 1; $node !== 0; $node = $edges[$previous[$node] ^ 1][0]) {
                $id = $previous[$node];
                $edges[$id][1]--;
                $edges[$id ^ 1][1]++;
            }
        }

        $assignments = [];
        foreach ($choiceEdges as $student => $choices) {
            foreach ($choices as $topicId => $id) {
                if ($edges[$id][1] === 0) {
                    $assignments[$student] = $topicId;
                    break;
                }
            }
        }
        return $assignments;
    }
}
